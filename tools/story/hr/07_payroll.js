/** Payroll: create → generate → submit → approve (expense) → mark paid, with the wrong-stage negatives, exports and payslips. */
const { start, go, save, state } = require('../lib');
const { req, check, errs } = require('./lib_hr');
const J = (r) => JSON.stringify(r.json || r.text).slice(0, 260);

(async () => {
  const { browser, page } = await start();
  await go(page, '/hr/payroll', 2500);
  const period = '2027-02';
  // leftovers of an earlier run: draft batches of this period
  const old = await req(page, 'GET', '/hr/payroll', { draw: 1, start: 0, length: 100 });
  for (const b of (old.json?.data || []).filter((x) => /February 2027/.test(JSON.stringify(x)))) { const d = await req(page, 'DELETE', `/hr/payroll/${b.id}`); console.log('  cleanup batch', b.id, d.status); }
  let r = await req(page, 'POST', '/hr/payroll', { pay_period: period, work_period_start: '2027-02-28', work_period_end: '2027-02-01', selection_mode: 'all' });
  check('Work period end before start rejected', r.status === 422 && /work_period_end/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', '/hr/payroll', { pay_period: 'February 2027', work_period_start: '2027-02-01', work_period_end: '2027-02-28', selection_mode: 'all' });
  check('Pay period in the wrong format rejected', r.status === 422 && /pay_period/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', '/hr/payroll', { pay_period: period, work_period_start: '2027-02-01', work_period_end: '2027-02-28', selection_mode: 'custom', staff_ids: [999999] });
  check('Unknown staff id rejected', r.status === 422, `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', '/hr/payroll', { pay_period: period, work_period_start: '2027-02-01', work_period_end: '2027-02-28', selection_mode: 'custom', staff_ids: [] });
  check('Custom selection with nobody is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);

  r = await req(page, 'POST', '/hr/payroll', { pay_period: period, work_period_start: '2027-02-01', work_period_end: '2027-02-28', description: 'HR story: payroll lifecycle', selection_mode: 'custom', staff_ids: [6, 7, 11], recover_staff_bills: 1 });
  const created = check('Batch created', r.status === 200 && r.json?.success, `${r.status} ${J(r)}`);
  if (!created) { await browser.close(); return; }
  const id = r.json.batch?.id || r.json.data?.id || r.json.id || r.json.batch_id;
  console.log('  batch id', id);
  r = await req(page, 'POST', `/hr/payroll/${id}/approve`);
  check('Approving a draft is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/mark-paid`, {});
  check('Marking a draft as paid is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/submit`);
  check('Submitting before generating is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/generate`);
  check('Generate payslips', r.status === 200 && r.json?.success !== false, `${r.status} ${J(r)}`);
  r = await req(page, 'GET', `/hr/payroll/${id}/payslips`);
  const slips = r.json?.payslips || r.json?.data || [];
  console.log('  payslips', slips.length, slips.slice(0, 3).map((x) => `${x.employee_name}: gross ${x.gross_salary} ded ${x.total_deductions} net ${x.net_salary}`).join(' | '));
  check('Payslips list has one row per staff', slips.length === 3, `${slips.length}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/submit`);
  check('Submit for approval', r.status === 200 && r.json?.success !== false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/reject`, {});
  check('Reject without reason → 422', r.status === 422, `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/generate`);
  check('Re-generating a submitted batch is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);
  r = await req(page, 'DELETE', `/hr/payroll/${id}`);
  check('Deleting a submitted batch is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/approve`);
  check('Approve → expense created', r.status === 200 && r.json?.success !== false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/approve`);
  check('Approving twice is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/revert-draft`);
  check('Reverting an approved batch is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);
  r = await req(page, 'DELETE', `/hr/payroll/${id}`);
  check('Deleting an approved batch is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);
  // downloads
  for (const u of [`/hr/payroll/${id}/export`, `/hr/payroll/${id}/payslip/${slips[0]?.item_id}/print`]) {
    const d = await page.evaluate(async (u) => { const x = await fetch(u); const b = await x.blob(); return { s: x.status, t: x.headers.get('content-type'), n: b.size }; }, u);
    check(`Download ${u.replace(/\d+/g, '#')}`, d.s === 200 && d.n > 200, JSON.stringify(d));
  }
  save({ hrPayroll: { batch: id, slip: slips[0]?.item_id } });
  await browser.close();
})();
