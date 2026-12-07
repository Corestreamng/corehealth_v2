/** Aged receivables after Act 6: the summary, then the organisation, staff and overdraft rows of the story. */
const { start, go, shot, delay } = require('./lib');

async function tabRow(page, tab, table, needle, name) {
  await page.click(tab);
  await delay(1200);
  // Paged tables: search for the story's row first
  await page.evaluate((t, n) => {
    if (window.$ && $.fn.dataTable && $.fn.dataTable.isDataTable(t)) $(t).DataTable().search(n).draw();
  }, table, needle);
  await delay(1000);
  await page.evaluate((t, n) => {
    const row = [...document.querySelectorAll(`${t} tbody tr`)].find((r) => r.innerText.includes(n));
    const el = row || document.querySelector(t);
    el.scrollIntoView({ block: 'center' });
    if (row) row.style.outline = '3px solid #f0ad4e';
  }, table, needle);
  await delay(700);
  await shot(page, name);
}

(async () => {
  const { browser, page } = await start();
  try {
    await go(page, '/accounting/reports/aged-receivables', 6000);
    await shot(page, 'aged-receivables-summary');
    await tabRow(page, '#organisation-tab', '#organisationTable', 'Apollos Technologies', 'aged-receivables-organisations');
    await tabRow(page, '#staff-tab', '#staffTable', 'Dung Salamatu', 'aged-receivables-staff');
    await tabRow(page, '#patient-tab', '#patientOverdrafts table', 'Lawal Esther', 'aged-receivables-overdraft');
  } finally { await browser.close(); }
})().catch((e) => { console.error(e.message); process.exit(1); });
