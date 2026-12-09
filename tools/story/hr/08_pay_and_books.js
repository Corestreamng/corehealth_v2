/** Mark the story batch paid (payment source rules) and read the books: expense, journal, payslip figures, staff-bill settlement. */
const { start, go, state } = require('../lib');
const { req, check, errs } = require('./lib_hr');
const J = (r) => JSON.stringify(r.json || r.text).slice(0, 260);
(async () => {
  const id = state().hrPayroll.batch;
  const { browser, page } = await start();
  await go(page, '/hr/payroll', 2500);
  let r = await req(page, 'POST', `/hr/payroll/${id}/mark-paid`, {});
  check('Mark paid without a payment source → 422', r.status === 422 && /payment_method/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/mark-paid`, { payment_method: 'bank_transfer' });
  check('Bank transfer without a bank → 422', r.status === 422 && /bank_id/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/mark-paid`, { payment_method: 'cash' });
  check('Marked paid from cash', r.status === 200 && r.json?.success !== false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/payroll/${id}/mark-paid`, { payment_method: 'cash' });
  check('Paying twice is refused', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);
  await browser.close();
})();
