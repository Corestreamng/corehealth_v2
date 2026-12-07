/**
 * Act 1: four ways stock comes in, through Tally Card → Add Batch (the real modal and its ledger preview).
 * Usage: node tools/story/01_intake.js [--preview-only=<shot name>]  (retake one modal shot without saving)
 */
const { start, go, shot, delay, save } = require('./lib');

const INTAKES = [
  { key: 'gloves', name: 'intake-credit', store: 3, product: 530, packaging: 197, qty: 2, cost: 15000, supplier: 1, type: 'credit', batch: 'PB-GLV-2612', notes: 'Two packs of 100 on 30-day credit' },
  { key: 'syringes', name: 'intake-cash', store: 3, product: 313, packaging: 443, qty: 5, cost: 3000, supplier: 2, type: 'cash', batch: 'PB-SYR-2612', notes: 'Bought for cash from the petty cash float' },
  { key: 'givingsets', name: 'intake-donation', store: 3, product: 985, packaging: '', qty: 100, cost: 0, supplier: 3, type: 'credit', donation: true, batch: 'PB-GVS-2612', notes: 'Donated by a church health committee' },
  { key: 'paracetamol', name: 'intake-opening', store: 2, product: 1075, packaging: '', qty: 1000, cost: 4, supplier: 4, type: 'opening_stock', batch: 'PB-PCM-2612', notes: 'Opening balance counted at go-live' },
];

(async () => {
  const { browser, page } = await start();
  const ids = {};
  const previewOnly = (process.argv.find((a) => a.startsWith('--preview-only=')) || '').split('=')[1];
  try {
    for (const it of INTAKES.filter((x) => !previewOnly || x.name === previewOnly)) {
      await go(page, '/inventory/store-workbench/tally-card', 3000);
      if (it.name === 'intake-credit' && !previewOnly) await shot(page, 'tally-card-before');
      await page.evaluate(() => $('#modal-add-batch').modal('show'));
      await delay(1200);
      await page.evaluate((it) => {
        $('#batch-store').val(String(it.store)).trigger('change');
        $('#batch-product').val(String(it.product)).trigger('change');
      }, it);
      await delay(2500); // packaging list loads
      await page.evaluate((it) => {
        if (it.packaging !== '') $('#batch-packaging').val(String(it.packaging)).trigger('change');
        $('#batch-number').val(it.batch);
        $('#batch-qty').val(it.qty).trigger('input');
        if (it.donation) { $('#tally_is_donation').prop('checked', true).trigger('change'); window.toggleTallyDonation && toggleTallyDonation(document.getElementById('tally_is_donation')); }
        else $('#batch-cost-price').val(it.cost).trigger('input').trigger('change');
        $(`#tally-acquisition-pills input[value="${it.type}"]`).prop('checked', true).trigger('change').closest('label').addClass('active').siblings().removeClass('active');
        $('#tally-batch-supplier').val(String(it.supplier)).trigger('change');
        $('#form-add-batch textarea[name="notes"]').val(it.notes);
        const d = new Date(); d.setFullYear(d.getFullYear() + 2);
        $('#batch-expiry-date').val(d.toISOString().slice(0, 10));
        window.updateTallyBatchGLPreview && updateTallyBatchGLPreview();
      }, it);
      await delay(1200);
      const modal = await page.$('#modal-add-batch .modal-content');
      await shot(page, it.name, modal ? { clip: await modal.boundingBox() } : {});
      if (previewOnly) continue;
      const resp = page.waitForResponse((r) => r.url().includes('manual-batch') && r.request().method() === 'POST', { timeout: 30000 });
      await page.click('#btn-submit-batch');
      const r = await resp;
      const body = await r.json().catch(() => ({}));
      console.log(it.key, r.status(), body.message || '');
      if (!body.batch) throw new Error(`intake ${it.key} failed: ${JSON.stringify(body).slice(0, 300)}`);
      ids[it.key] = { batch_id: body.batch.id, batch_number: body.batch.batch_number, journal_entry_id: body.batch.journal_entry_id ?? null };
      await delay(1500);
    }
    if (previewOnly) return;
    save({ intake: ids });
    await go(page, '/inventory/store-workbench/tally-card', 3500);
    await shot(page, 'tally-card-after-intake');
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e.message); process.exit(1); });
