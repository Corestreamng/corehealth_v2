/** Act 7, last step: Accounts approves the January payroll expense (already in the ledger, so no second entry). */
const { start, go, shot, delay, api } = require('./lib');
(async () => {
  const expenseId = Number(process.argv[2]);
  const { browser, page } = await start();
  try {
    await go(page, `/inventory/expenses/${expenseId}`, 4000);
    await shot(page, 'payroll-expense-pending');
    const r = await api(page, 'POST', `/inventory/expenses/${expenseId}/approve`, {});
    console.log('approve', r.message);
    await go(page, `/inventory/expenses/${expenseId}`, 4000);
    await shot(page, 'payroll-expense-approved');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e.message); process.exit(1); });
