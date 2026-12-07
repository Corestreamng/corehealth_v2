/**
 * Tally card views for the playbook: each product's movement in the Central Store and the ward store.
 */
const { start, go, shot, delay } = require('./lib');

const VIEWS = [
  { name: 'tally-card-after-intake', store: 3, product: 530, label: 'DISPOSABLE GLOVES(STORE)' },
  { name: 'tally-card-ward-gloves', store: 7, product: 530, label: 'DISPOSABLE GLOVES(STORE)', details: { tx: 149755, name: 'tally-line-details-departmental' } },
  { name: 'tally-card-pharmacy-paracetamol', store: 2, product: 1075, label: 'PARACETAMOL 500MG (PHARMACY)' },
];

(async () => {
  const { browser, page } = await start();
  try {
    for (const v of VIEWS) {
      await go(page, '/inventory/store-workbench/tally-card', 3000);
      await page.evaluate((v) => {
        $('#filter-store').val(String(v.store)).trigger('change');
      }, v);
      await delay(1500);
      await page.evaluate((v) => {
        const $p = $('#filter-product');
        if (!$p.find(`option[value="${v.product}"]`).length) $p.append(new Option(v.label, v.product, true, true));
        $p.val(String(v.product)).trigger('change');
        const today = new Date().toISOString().slice(0, 10);
        $('#filter-from, [name="date_from"], #filter-date-from').first().val(today);
        $('#btn-apply-filter').trigger('click');
      }, v);
      await page.waitForFunction(() => {
        const card = [...document.querySelectorAll('div')].find((d) => d.children.length <= 3 && /^BALANCE/.test(d.innerText.trim()));
        return card && /\d/.test(card.innerText);
      }, { timeout: 90000 }).catch(() => console.log('  (balance not loaded)'));
      await delay(1500);
      await page.evaluate(() => {
        const th = [...document.querySelectorAll('th')].find((t) => /DATE/.test(t.innerText));
        if (th) { th.scrollIntoView({ block: 'start' }); window.scrollBy(0, -200); }
      });
      await delay(800);
      await shot(page, v.name);
      if (v.details) {
        await page.evaluate((txid) => $(`.btn-row-details[data-txid="${txid}"]`).first().trigger('click'), v.details.tx);
        await page.waitForFunction(() => /Ledger/.test(document.querySelector('#tally-line-body')?.innerText || ''), { timeout: 20000 }).catch(() => {});
        await delay(1200);
        const box = await page.$('#modal-tally-line .modal-content');
        await shot(page, v.details.name, box ? { clip: await box.boundingBox() } : {});
        await page.evaluate(() => { const b = document.querySelector('#modal-tally-line .modal-body'); b.scrollTop = b.scrollHeight; });
        await delay(600);
        await shot(page, v.details.name + '-ledger', box ? { clip: await box.boundingBox() } : {});
        await page.evaluate(() => $('#modal-tally-line').modal('hide'));
        await delay(800);
      }
    }
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e.message); process.exit(1); });
