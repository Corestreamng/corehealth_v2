/** Leave lifecycle through the same endpoints the forms use: validation, balances, approval stages, reject, cancel, recall. */
const { start, go, save, state } = require('../lib');
const { req, check, errs } = require('./lib_hr');
const iso = (d) => d.toISOString().slice(0, 10);
const plus = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return iso(d); };

(async () => {
  const { browser, page } = await start();
  await go(page, '/hr/leave-requests', 2500);
  const staffRes = await req(page, 'GET', '/hr/staff-registry/data', { draw: 1, start: 0, length: 40, 'search[value]': '', 'filters[employment_status]': 'active' });
  const staff = staffRes.json.data.filter((s) => s.employment_status === 'active');
  const a = staff[5], b = staff[6];
  console.log('applicant', a.id, a.employee_id, 'relief', b.id);
  const types = (await req(page, 'GET', '/hr/leave-types', { draw: 1, start: 0, length: 50 })).json.data;
  const annual = types.find((t) => t.code === 'ANL');

  // 1 validation
  let r = await req(page, 'POST', '/hr/leave-requests', {});
  check('Empty leave form is rejected with field errors', r.status === 422 && /staff_id/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', '/hr/leave-requests', { staff_id: a.id, leave_type_id: annual.id, start_date: plus(-3), end_date: plus(2), reason: 'x' });
  check('Start date in the past is rejected', r.status === 422 && /start_date/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', '/hr/leave-requests', { staff_id: a.id, leave_type_id: annual.id, start_date: plus(30), end_date: plus(25), reason: 'x' });
  check('End before start is rejected', r.status === 422 && /end_date/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', '/hr/leave-requests', { staff_id: a.id, relief_staff_id: a.id, leave_type_id: annual.id, start_date: plus(30), end_date: plus(32), reason: 'x' });
  check('Relief staff same as applicant is rejected', r.status === 422 && /relief_staff_id/.test(errs(r)), `${r.status} ${errs(r)}`);

  // 2 balance
  r = await req(page, 'GET', `/hr/leave-balances/${a.id}`);
  console.log('  balances:', JSON.stringify(r.json || r.text).slice(0, 300));
  r = await req(page, 'POST', '/hr/leave-balances/initialize', { year: new Date().getFullYear(), staff_ids: [a.id] });
  console.log('  initialize:', r.status, JSON.stringify(r.json || r.text).slice(0, 200));

  // 3 notice period (14 days) and over-balance
  r = await req(page, 'POST', '/hr/leave-requests', { staff_id: a.id, leave_type_id: annual.id, start_date: plus(2), end_date: plus(4), reason: 'Short notice test' });
  check('Short notice (<14 days) is refused with a reason', r.status >= 400 && /notice/i.test(JSON.stringify(r.json)), `${r.status} ${JSON.stringify(r.json).slice(0, 160)}`);
  r = await req(page, 'POST', '/hr/leave-requests', { staff_id: a.id, leave_type_id: annual.id, start_date: plus(30), end_date: plus(90), reason: 'Over balance test' });
  check('More days than allowed is refused', r.status >= 400, `${r.status} ${JSON.stringify(r.json).slice(0, 200)}`);

  // 4 happy path
  r = await req(page, 'POST', '/hr/leave-requests', { staff_id: a.id, relief_staff_id: b.id, leave_type_id: annual.id, start_date: plus(30), end_date: plus(34), reason: 'Annual rest — HR story', handover_notes: 'Ward cover by relief', contact_during_leave: '0800000000' });
  const ok = check('Valid request is created', r.status === 200 && r.json?.success, `${r.status} ${JSON.stringify(r.json).slice(0, 220)}`);
  if (!ok) { await browser.close(); return; }
  const id = r.json.data.id;
  console.log('  request', id, r.json.data.request_number, r.json.data.status, 'days', r.json.data.total_days);
  r = await req(page, 'POST', '/hr/leave-requests', { staff_id: a.id, leave_type_id: annual.id, start_date: plus(32), end_date: plus(36), reason: 'Overlap' });
  check('Overlapping request is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${JSON.stringify(r.json).slice(0, 200)}`);

  // 5 approvals
  r = await req(page, 'POST', `/hr/leave-requests/${id}/supervisor-approve`, { comments: 'again' });
  console.log('  supervisor-approve again →', r.status, r.redirected ? 'redirected→' + r.url : '', JSON.stringify(r.json || r.text).slice(0, 160));
  r = await req(page, 'POST', `/hr/leave-requests/${id}/reject`, {});
  check('Reject without reason → 422', r.status === 422, `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', `/hr/leave-requests/${id}/hr-approve`, { comments: 'Approved in story' });
  console.log('  hr-approve →', r.status, r.redirected ? 'redirected→' + r.url : '', JSON.stringify(r.json || r.text).slice(0, 160));
  let cur = await req(page, 'GET', `/hr/leave-requests/${id}`);
  console.log('  after hr-approve show:', cur.status, JSON.stringify((cur.json || {}).data || cur.json || cur.text).slice(0, 260));
  r = await req(page, 'POST', `/hr/leave-requests/${id}/hr-approve`, { comments: 'twice' });
  const failedSilently = r.status < 400 && !r.json;
  check('A failed approval (already approved) reports an error, not success', !failedSilently, `${r.status} ${r.redirected ? 'redirect→' + r.url : ''} ${JSON.stringify(r.json || r.text).slice(0, 140)}`);
  r = await req(page, 'POST', `/hr/leave-requests/${id}/recall`, { reason: 'Ward emergency' });
  console.log('  recall →', r.status, JSON.stringify(r.json || r.text).slice(0, 160));
  save({ hrLeave: { staff: a.id, relief: b.id, request: id, type: annual.id } });
  await browser.close();
})();
