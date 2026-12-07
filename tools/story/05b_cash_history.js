/** Retake the cash patient's dispensing history after the Patient Paid column fix. */
const { start, go, shot, delay } = require('./lib');
(async () => {
  const { browser, page } = await start();
  try {
    await go(page, '/pharmacy-workbench?patient_id=100360', 5000);
    await page.evaluate(() => document.querySelector('[data-tab="history"]')?.click());
    await page.waitForFunction(() => /PARACETAMOL/.test(document.body.innerText) && /Dispensing History/.test(document.body.innerText), { timeout: 20000 }).catch(() => {});
    await delay(2000);
    await shot(page, 'pharmacy-cash-dispensed');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e.message); process.exit(1); });
