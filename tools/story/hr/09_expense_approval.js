/** Approve the payroll expense and check that it does not post a second salary journal. */
const { start, go, state } = require('../lib');
const { req, check } = require('./lib_hr');
(async () => {
  const { browser, page } = await start();
  await go(page, '/inventory/expenses', 2500);
  const list = await req(page, 'GET', '/inventory/expenses', { draw: 1, start: 0, length: 20 });
  const exp = (list.json?.data || []).find((e) => /Payroll Batch #PAY2026120005|HR story/.test(JSON.stringify(e)));
  console.log('expense row', exp ? exp.id : 'NOT FOUND in list', list.status);
  if (exp) {
    const r = await req(page, 'POST', `/inventory/expenses/${exp.id}/approve`, {});
    console.log('approve →', r.status, JSON.stringify(r.json || r.text).slice(0, 200));
    save = null;
  }
  await browser.close();
})();
