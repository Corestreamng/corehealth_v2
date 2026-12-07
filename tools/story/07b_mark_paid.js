/** Act 7, step 4 on its own: HR marks the January batch paid through the action modal. */
const { start, go, shot, delay, state } = require('./lib');
(async () => {
  const batchId = Number(process.argv[2] || state().payroll?.batch_id || 12);
  const { browser, page } = await start();
  try {
    await go(page, '/hr/payroll', 6000);
    await page.evaluate((id) => { const b = document.createElement('button'); b.className = 'mark-paid-btn d-none'; b.dataset.id = id; document.body.appendChild(b); b.click(); }, batchId);
    await page.waitForSelector('#actionModal.show', { timeout: 10000 });
    await delay(1000);
    await page.evaluate(() => {
      $('#actionPaymentMethod').val('bank_transfer').trigger('change');
      $('#actionBankId').val('1').trigger('change');
      $('#actionComments').val('Paid by bank transfer, Zenith');
    });
    await delay(700);
    const am = await page.$('#actionModal .modal-content');
    await shot(page, 'payroll-mark-paid', { clip: await am.boundingBox() });
    const paidResp = page.waitForResponse((r) => r.url().includes(`/hr/payroll/${batchId}/mark-paid`), { timeout: 60000 });
    await page.click('#actionSubmitBtn');
    const pr = await paidResp;
    console.log('mark paid', pr.status(), (await pr.text()).slice(0, 200));
    await delay(3000);
    await shot(page, 'payroll-batch-paid');

    await go(page, '/audit-workbench/receivables-debtors', 7000);
    await page.click('#payroll-deductions-tab');
    await page.waitForFunction(() => document.getElementById('payroll-deductions').classList.contains('show'), { timeout: 10000 });
    await delay(3000);
    await page.evaluate(() => document.querySelector('#payroll-deductions-tab').scrollIntoView({ block: 'start' }));
    await delay(500);
    await shot(page, 'audit-payroll-deductions');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e.message); process.exit(1); });
