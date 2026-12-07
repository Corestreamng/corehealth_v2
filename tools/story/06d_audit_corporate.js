/** Ops Audit, Corporate / Retainership tab: the organisation's bill after audit and the part payment. */
const { start, go, shot, delay } = require('./lib');
(async () => {
  const { browser, page } = await start();
  try {
    // The zone restores its first tab while it starts up: click only after that
    await go(page, '/audit-workbench/receivables-debtors', 7000);
    await page.click('#corporate-tab');
    await page.waitForFunction(() => document.getElementById('corporate').classList.contains('show'), { timeout: 10000 });
    await page.waitForFunction(() => [...document.querySelectorAll('#table-corporate-retainership tbody tr')].some((r) => r.innerText.includes('Apollos')), { timeout: 30000 });
    await delay(1000);
    await page.evaluate(() => {
      const rows = [...document.querySelectorAll('#table-corporate-retainership tbody tr')];
      const row = rows.find((r) => r.innerText.includes('5,735'));
      document.querySelector('#corporate-tab').scrollIntoView({ block: 'start' });
      window.scrollBy(0, -80);
      if (row) row.style.outline = '3px solid #28a745';
    });
    await delay(800);
    await shot(page, 'audit-organisation-bill-audited');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e.message); process.exit(1); });
