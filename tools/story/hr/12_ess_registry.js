/** ESS as the demo doctor (leave request/cancel, profile, password, payslips, calendar) and the staff registry (filters, detail, alerts, export, reports). */
const { start, go } = require('../lib');
const { req, check, errs } = require('./lib_hr');
const plus = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };
const J = (r) => JSON.stringify(r.json || r.text).slice(0, 220);
(async () => {
  const doc = await start({ email: 'doctor@demo.corestream.ng', password: 'CoreHealthDemo2026' });
  const p = doc.page;
  await go(p, '/hr/ess/my-leave', 2000);
  const url = p.url();
  check('Demo doctor reaches ESS after the suspension/termination test', /hr\/ess/.test(url), url);
  const types = await req(p, 'GET', '/hr/ess/my-leave/request');
  let r = await req(p, 'POST', '/hr/ess/my-leave/request', { leave_type_id: 1, start_date: plus(40), end_date: plus(44), reason: 'ESS story leave' });
  console.log('  ess request →', r.status, J(r));
  const mine = await req(p, 'GET', '/hr/ess/my-leave', { draw: 1, start: 0, length: 20 });
  const row = (mine.json?.data || [])[0];
  console.log('  my leave rows', mine.json?.recordsTotal, row ? row.id + ' ' + row.status : '');
  if (row && /pending/.test(row.status)) { r = await req(p, 'POST', `/hr/ess/my-leave/${row.id}/cancel`); check('ESS cancel own pending request', r.status === 200 && r.json?.success !== false, `${r.status} ${J(r)}`); }
  r = await req(p, 'PUT', '/hr/ess/my-profile', { phone_number: '' });
  console.log('  profile empty put →', r.status, J(r));
  r = await req(p, 'POST', '/hr/ess/my-profile/password', { current_password: 'wrong', password: 'abc', password_confirmation: 'abd' });
  check('Password change with wrong current/short/mismatch rejected', r.status === 422, `${r.status} ${errs(r)}`);
  for (const u of ['/hr/ess', '/hr/ess/my-payslips', '/hr/ess/my-calendar/events?start=2026-12-01&end=2027-01-31', '/hr/ess/team-calendar/events?start=2026-12-01&end=2027-01-31', '/hr/ess/team-approvals', '/hr/ess/my-disciplinary/data']) {
    const x = await req(p, 'GET', u); check(`ESS GET ${u.split('?')[0]}`, x.status === 200, String(x.status));
  }
  r = await req(p, 'GET', '/hr/workbench');
  check('A doctor cannot open the HR workbench', r.status === 403, String(r.status));
  r = await req(p, 'POST', '/hr/payroll', { pay_period: '2027-03' });
  check('A doctor cannot create payroll', r.status === 403, String(r.status));
  await doc.browser.close();

  const { browser, page } = await start();
  await go(page, '/hr/staff-registry', 2500);
  const base = { draw: 1, start: 0, length: 10, 'search[value]': '' };
  r = await req(page, 'GET', '/hr/staff-registry/data', base);
  check('Registry list', r.status === 200 && r.json.recordsTotal > 0, `${r.json?.recordsTotal} staff`);
  for (const f of [{ department_id: 14 }, { status: 'active' }, { gender: 'Female' }, { employment_type: 'Full time' }]) {
    const x = await req(page, 'GET', '/hr/staff-registry/data', { ...base, ...f });
    check(`Registry filter ${JSON.stringify(f)}`, x.status === 200, `${x.status} ${x.json?.recordsFiltered}`);
  }
  r = await req(page, 'GET', '/hr/staff-registry/staff/6/detail'); check('Staff detail', r.status === 200, String(r.status));
  r = await req(page, 'GET', '/hr/staff-registry/alerts'); check('Registry alerts', r.status === 200, J(r).slice(0, 100));
  r = await req(page, 'GET', '/hr/tracking/staff/6'); check('Tracking profile', r.status === 200, String(r.status));
  r = await req(page, 'GET', '/hr/leave-calendar/stats'); check('Leave calendar stats', r.status === 200, String(r.status));
  r = await req(page, 'GET', '/hr/leave-calendar/conflicts', { start_date: plus(1), end_date: plus(30) }); check('Leave calendar conflicts', r.status === 200, `${r.status} ${J(r).slice(0, 80)}`);
  r = await req(page, 'GET', '/hr/workbench/stats'); check('Workbench stats', r.status === 200, J(r).slice(0, 120));
  await go(page, '/hr/reports', 2000);
  const reportLinks = await page.evaluate(() => [...document.querySelectorAll('a[href*="/hr/"], form[action*="/hr/"]')].map((a) => a.href || a.action).filter((v, i, a) => a.indexOf(v) === i).slice(0, 15));
  console.log('  report links:', reportLinks.join(' '));
  await browser.close();
})();
