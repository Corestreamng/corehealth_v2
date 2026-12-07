/**
 * Act 6: Ops Audit releases the credit bills into receivables; Accounts reads aged receivables;
 * Apollos Technologies pays part of its bill by transfer.
 * Usage: node tools/story/06_audit_receivables.js [--settle-only]
 */
const { start, go, shot, delay, save, state, api } = require('./lib');

async function stampRow(page, tableSel, needle, key) {
  await page.waitForFunction((t, n) => [...document.querySelectorAll(`${t} tbody tr`)].some((r) => r.innerText.includes(n)), { timeout: 30000 }, tableSel, needle);
  await delay(800);
  await page.evaluate((t, n) => {
    const row = [...document.querySelectorAll(`${t} tbody tr`)].find((r) => r.innerText.includes(n));
    row.scrollIntoView({ block: 'center' });
    row.style.outline = '3px solid #f0ad4e';
  }, tableSel, needle);
  await shot(page, `audit-${key}-awaiting`);
  await page.evaluate((t, n) => {
    const row = [...document.querySelectorAll(`${t} tbody tr`)].find((r) => r.innerText.includes(n));
    row.querySelector('.audit-tick-btn').click();
  }, tableSel, needle);
  await page.waitForSelector('#universalStampModal.show', { timeout: 10000 });
  await page.click('#stamp_confirm_check');
  await delay(700);
  const modal = await page.$('#universalStampModal .modal-content');
  await shot(page, `audit-${key}-stamp`, { clip: await modal.boundingBox() });
  const resp = page.waitForResponse((r) => r.url().includes('/audit/mark/stamp'), { timeout: 20000 });
  await page.click('#btnSubmitUniversalStamp');
  const r = await resp;
  console.log(key, 'stamp', r.status());
  await delay(3000);
  await page.evaluate(() => document.querySelectorAll('.swal2-confirm').forEach((b) => b.click()));
  await page.waitForFunction((t, n) => [...document.querySelectorAll(`${t} tbody tr`)].some((r) => r.innerText.includes(n) && !r.innerText.includes('Awaiting audit')), { timeout: 30000 }, tableSel, needle).catch(() => {});
  await page.evaluate((t, n) => {
    const row = [...document.querySelectorAll(`${t} tbody tr`)].find((r) => r.innerText.includes(n));
    if (row) { row.scrollIntoView({ block: 'center' }); row.style.outline = '3px solid #28a745'; }
  }, tableSel, needle);
  await delay(600);
  await shot(page, `audit-${key}-released`);
}

(async () => {
  const { browser, page } = await start();
  const s = state();
  try {
    if (!process.argv.includes('--settle-only')) {
      await go(page, '/audit-workbench/receivables-debtors', 5000);
      await stampRow(page, '#table-staff-receivables', 'Staff bill #442', 'staff-bill');

      await page.click('#corporate-tab');
      await delay(2000);
      await stampRow(page, '#table-corporate-retainership', 'Apollos Technologies', 'organisation-bill');

      await go(page, '/accounting/reports/aged-receivables', 5000);
      await shot(page, 'aged-receivables-before-settlement');
    }

    // Apollos Technologies pays ₦15,000 of ₦20,735 by bank transfer
    await go(page, '/admin/organizations/1/bills', 4000);
    await page.evaluate(() => {
      document.querySelectorAll('.bill-checkbox').forEach((c) => { if (c.value === '2') { c.click(); } });
    });
    await delay(500);
    await page.select('#payment_method', 'TRANSFER').catch(() => {});
    await page.evaluate(() => { const b = document.querySelector('#bank_id'); if (b) { b.value = '1'; b.dispatchEvent(new Event('change', { bubbles: true })); } });
    await page.evaluate(() => { const a = document.querySelector('#amount_paid'); a.value = '15000'; a.dispatchEvent(new Event('input', { bubbles: true })); });
    await page.evaluate(() => { const n = document.querySelector('[name="notes"]'); if (n) n.value = 'Part payment, December statement'; });
    await delay(800);
    await shot(page, 'organisation-settlement-form');
    await Promise.all([page.waitForNavigation({ timeout: 30000 }).catch(() => {}), page.evaluate(() => document.querySelector('#settlementForm').submit())]);
    await delay(2500);
    await shot(page, 'organisation-settlement-after');

    await go(page, '/accounting/reports/aged-receivables', 5000);
    await shot(page, 'aged-receivables-after-settlement');
    save({ audit: { staff_bill: 442, organisation_bill: 2, organisation_paid: 15000 } });
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e.message); process.exit(1); });
