/** Every HR create form posted empty: expect a 422 listing the required fields (never a 500, a redirect or a false success). */
const { start, go } = require('../lib');
const { req, check } = require('./lib_hr');
const FORMS = [['/hr/cadres', '/hr/cadres'], ['/hr/grade-levels', '/hr/grade-levels'], ['/hr/units', '/hr/units'], ['/hr/leave-types', '/hr/leave-types'],
  ['/hr/pay-heads', '/hr/pay-heads'], ['/hr/salary-profiles', '/hr/salary-profiles'], ['/hr/promotions', '/hr/promotions'], ['/hr/qualifications', '/hr/qualifications'],
  ['/hr/trainings', '/hr/trainings'], ['/hr/medical-exams', '/hr/medical-exams'], ['/hr/follow-ups', '/hr/follow-ups'], ['/hr/payroll', '/hr/payroll'],
  ['/hr/leave-balances/adjust', '/hr/leave-balances'], ['/hr/leave-balances/initialize', '/hr/leave-balances'], ['/hr/payroll/check-duplicates', '/hr/payroll'],
  ['/hr/master-import/import', '/hr/master-import'], ['/hr/qualifications/import', '/hr/qualifications'], ['/hr/trainings/import', '/hr/trainings'],
  ['/hr/ess/my-leave/request', '/hr/ess/my-leave'], ['/hr/ess/my-profile/password', '/hr/ess/my-profile']];
(async () => {
  const { browser, page } = await start();
  for (const [url, from] of FORMS) {
    await go(page, from, 1200);
    const r = await req(page, 'POST', url, {});
    const fields = r.json?.errors ? Object.keys(r.json.errors).join(', ') : '';
    check(`POST ${url} empty`, r.status === 422, `${r.status}${r.redirected ? ' redirect→' + r.url : ''} ${fields || (r.json?.message || r.text || '').slice(0, 120)}`);
  }
  await browser.close();
})();
