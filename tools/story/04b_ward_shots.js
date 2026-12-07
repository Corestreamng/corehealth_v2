/**
 * Act 4 screenshots (retake-safe): the ward's billed consumables, the drug-chart overview with the
 * ward-stock dose, and My Stock for the ward before/after departmental use.
 */
const { start, go, shot, delay, freshShift } = require('./lib');

const PATIENT = 99507;
const WARD = 7;

async function openPatient(page, tab) {
  await go(page, '/nursing-workbench', 3500);
  await page.evaluate((id) => window.loadPatient && loadPatient(id), PATIENT);
  await delay(4500);
  await page.evaluate((tab) => document.querySelector(`.workspace-tab[data-tab="${tab}"]`)?.click(), tab);
  await delay(2500);
}

(async () => {
  const { browser, page } = await start();
  try {
    await freshShift(page, 2);
    await openPatient(page, 'billing');
    await page.evaluate(() => document.querySelector('#billing-consumables-tab')?.click());
    await delay(1500);
    await shot(page, 'nurse-consumables-tab');
    await page.evaluate(() => document.querySelector('#billing-history-tab')?.click());
    await page.waitForFunction(() => document.querySelectorAll('#billing-history-table tbody tr td:not(.dataTables_empty)').length > 4, { timeout: 30000 }).catch(() => {});
    await delay(2000);
    await shot(page, 'nurse-consumables-billed');

    await openPatient(page, 'medication');
    await page.evaluate(() => document.querySelector('#med-overview-tab')?.click());
    await page.waitForFunction(() => !/Loading overview/.test(document.querySelector('#med-overview-content')?.innerText || 'Loading overview'), { timeout: 40000 }).catch(() => {});
    await delay(1500);
    await page.evaluate(() => { const c = document.querySelector('#med-overview-content'); if (c) { c.scrollIntoView({ block: 'start' }); window.scrollBy(0, -120); } });
    await delay(800);
    await shot(page, 'nurse-drug-chart-ward-stock');

    await go(page, `/inventory/requisitions/my-stock?store_id=${WARD}`, 3500);
    await page.type('input[placeholder*="Search product"]', 'GLOVES').catch(() => {});
    await delay(2500);
    await shot(page, 'my-stock-ward');
    await page.evaluate(() => document.querySelector('#history-tab')?.click());
    await delay(3500);
    await page.evaluate(() => { const t = document.querySelector('#history-pane table'); if (t) { t.scrollIntoView({ block: 'start' }); window.scrollBy(0, -260); } });
    await delay(800);
    await shot(page, 'my-stock-after-use');
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e.message); process.exit(1); });
