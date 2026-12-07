/**
 * Act 7: HR runs January's payroll with "Deduct staff bills" on. Dung Salamatu's audited staff bill
 * (₦28,700, Obi Sunday's checkout) is deducted on her payslip; Mark as Paid settles it; Accounts
 * approves the payroll expense (no second posting).
 * Usage: node tools/story/07_payroll.js
 */
const { start, go, shot, delay, save, api } = require('./lib');

(async () => {
  const { browser, page } = await start();
  const out = {};
  try {
    // 1. HR creates the batch
    await go(page, '/hr/payroll', 5000);
    await page.click('#createBatchBtn');
    await page.waitForSelector('#createBatchModal.show', { timeout: 10000 });
    await page.evaluate(() => {
      const set = (id, v) => { const el = document.getElementById(id); el.value = v; el.dispatchEvent(new Event('change', { bubbles: true })); el.dispatchEvent(new Event('input', { bubbles: true })); };
      set('pay_period', '2027-01');
      set('work_period_start', '2027-01-01');
      set('work_period_end', '2027-01-31');
      const d = document.querySelector('#createBatchForm [name="description"]'); if (d) d.value = 'January 2027 salaries';
    });
    await page.waitForFunction(() => !document.getElementById('createBatchSubmitBtn').disabled, { timeout: 30000 });
    await delay(800);
    const modal = await page.$('#createBatchModal .modal-content');
    await shot(page, 'payroll-create-batch', { clip: await modal.boundingBox() });
    const resp = page.waitForResponse((r) => r.request().method() === 'POST' && /\/hr\/payroll$/.test(r.url()), { timeout: 60000 });
    await page.click('#createBatchSubmitBtn');
    const body = await (await resp).json();
    const batchId = body.data?.id;
    console.log('batch', batchId, body.message);
    out.batch_id = batchId;
    await delay(3000);

    // 2. The payslips: Dung Salamatu's shows the staff bill recovery
    await go(page, `/hr/payroll/${batchId}/payslips`, 4000);
    await shot(page, 'payroll-payslips');
    const printUrl = await page.evaluate(() => {
      const row = [...document.querySelectorAll('tr, .card, .payslip')].find((r) => /Dung Salamatu/.test(r.innerText) && r.querySelector('a[href*="/payslip/"]'));
      return row ? row.querySelector('a[href*="/payslip/"]').getAttribute('href') : null;
    });
    console.log('payslip', printUrl);
    if (printUrl) {
      await go(page, printUrl, 3000);
      await shot(page, 'payroll-payslip-staff-bill-recovery');
    }

    // 3. Submit and approve (HR, then the approver)
    await go(page, '/hr/payroll', 4000);
    await api(page, 'POST', `/hr/payroll/${batchId}/submit`, { comments: 'January salaries for approval' });
    await api(page, 'POST', `/hr/payroll/${batchId}/approve`, { comments: 'Approved' });
    console.log('submitted and approved');

    // 4. Mark as paid through the action modal (bank transfer from Zenith)
    await go(page, '/hr/payroll', 5000);
    await page.evaluate((id) => { const b = document.createElement('button'); b.className = 'mark-paid-btn d-none'; b.dataset.id = id; document.body.appendChild(b); b.click(); }, batchId);
    await page.waitForSelector('#actionModal.show', { timeout: 10000 });
    await page.select('#actionPaymentMethod', 'bank_transfer');
    await delay(500);
    await page.select('#actionBankId', '1').catch(() => {});
    await page.evaluate(() => { const c = document.querySelector('#actionForm [name="comments"]'); if (c) c.value = 'Paid by bank transfer, Zenith'; });
    await delay(600);
    const am = await page.$('#actionModal .modal-content');
    await shot(page, 'payroll-mark-paid', { clip: await am.boundingBox() });
    const paidResp = page.waitForResponse((r) => r.url().includes(`/hr/payroll/${batchId}/mark-paid`), { timeout: 60000 });
    await page.click('#actionSubmitBtn');
    const pr = await paidResp;
    console.log('mark paid', pr.status());
    await delay(3000);

    // 5. Ops Audit: the deduction is recovered
    await go(page, '/audit-workbench/receivables-debtors', 7000);
    await page.click('#payroll-deductions-tab');
    await page.waitForFunction(() => document.getElementById('payroll-deductions').classList.contains('show'), { timeout: 10000 });
    await delay(3000);
    await page.evaluate(() => document.querySelector('#payroll-deductions-tab').scrollIntoView({ block: 'start' }));
    await delay(500);
    await shot(page, 'audit-payroll-deductions');
    save({ payroll: out });
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e.message); process.exit(1); });
