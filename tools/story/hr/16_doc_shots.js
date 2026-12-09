/** Screenshots for the HR lifecycle playbook page, from the demo records the walk leaves behind. */
const { start, go, shot, delay, api } = require('../lib');
(async () => {
  const { browser, page } = await start({ width: 1440, height: 900 });
  const N = 'hr-';
  const click = (sel) => page.evaluate((s) => document.querySelector(s).click(), sel);
  await go(page, '/hr/leave-requests', 3500); await shot(page, N + 'leave-requests');
  await click('#addRequestBtn'); await delay(1800); await shot(page, N + 'leave-new');
  await page.evaluate(() => $('#leaveRequestModal').modal('hide')); await delay(600);
  await go(page, '/hr/disciplinary', 3500); await shot(page, N + 'disciplinary');
  await click('#addQueryBtn'); await delay(1500); await shot(page, N + 'query-new');
  await go(page, '/hr/suspensions', 3500); await shot(page, N + 'suspensions');
  await go(page, '/hr/terminations', 3500); await shot(page, N + 'terminations');
  await go(page, '/hr/payroll', 3500); await shot(page, N + 'payroll');
  await page.evaluate(() => { const b = [...document.querySelectorAll('button,a')].find((x) => /PAY2026120005/.test(x.closest('tr')?.innerText || '') && /view|eye/i.test(x.className + x.title + x.innerHTML)); if (b) b.click(); }); await delay(2500); await shot(page, N + 'payroll-batch');
  await go(page, '/hr/master-import', 2500);
  await (await page.$('#importFile')).uploadFile('/tmp/claude-1000/s/657099352241/scratchpad/imp/update_missing.csv');
  await page.select('select[name=mode]', 'update');
  await page.evaluate(() => { document.querySelector('#importFile').removeAttribute('required'); $('#masterImportForm').trigger('submit'); }); await delay(3000); await shot(page, N + 'import-result');
  await browser.close();
})();
