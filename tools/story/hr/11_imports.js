/** Master import through the real form: wrong file type, header-only, unknown staff for update, row without a name. Nothing valid is imported. */
const { start, go, delay, BASE } = require('../lib');
const { check } = require('./lib_hr');
const D = process.env.IMPORT_DIR || '/tmp/claude-1000/s/657099352241/scratchpad/imp';
(async () => {
  const { browser, page } = await start();
  let last = null;
  page.on('response', async (r) => { if (r.request().method() === 'POST' && /import/.test(r.url())) { let b = ''; try { b = (await r.text()).slice(0, 400); } catch (e) {} last = { s: r.status(), b }; } });
  const cases = [['bad.txt', 'both', (x) => x.s >= 400 || /error|invalid|must be/i.test(x.b)], ['header_only.csv', 'both', null], ['update_missing.csv', 'update', (x) => /not found/i.test(x.b)], ['no_name.csv', 'update', null]];
  for (const [file, mode, expect] of cases) {
    await go(page, '/hr/master-import', 2000); last = null;
    await page.select('select[name=mode]', mode);
    await (await page.$('#importFile')).uploadFile(`${D}/${file}`);
    await page.evaluate(() => { document.querySelector('#importFile').removeAttribute('required'); $('#masterImportForm').trigger('submit'); });
    await delay(3500);
    const shown = await page.evaluate(() => document.querySelector('#importResult')?.innerText.replace(/\s+/g, ' ').slice(0, 220) || '');
    check(`Import ${file} (${mode})`, !!last && last.s < 500 && (!expect || expect(last)) && shown.length > 0, `${last ? last.s : 'no request'} | on screen: ${shown || 'NOTHING'} | ${last ? last.b.replace(/\s+/g, ' ').slice(0, 140) : ''}`);
  }
  await browser.close();
})();
