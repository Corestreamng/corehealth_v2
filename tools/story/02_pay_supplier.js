/**
 * Act 2: Accounts sees the credit batch in Aged Payables → Credit Batches and pays part of it.
 */
const { start, go, shot, delay, save, state, api } = require('./lib');

(async () => {
  const { browser, page } = await start();
  const s = state();
  try {
    await go(page, '/accounting/reports/aged-payables', 3000);
    await page.evaluate(() => document.querySelector('#batch-tab')?.click());
    await delay(1000);
    await shot(page, 'aged-payables-credit-batches');

    // Open Pay for the gloves batch
    await page.evaluate((id) => $(`.pay-batch-btn[data-id="${id}"]`).trigger('click'), s.intake.gloves.batch_id);
    await delay(1000);
    await page.evaluate(() => {
      $('#pay_batch_method').val('bank_transfer').trigger('change');
      $('#pay_batch_bank').val($('#pay_batch_bank option').filter((i, o) => /zenith/i.test(o.text)).val()).trigger('change');
      $('#pay_batch_amount').val('20000').trigger('input');
      $('#payBatchForm [name="reference_number"]').val('ZEN-TRF-261207-01');
    });
    await delay(600);
    const modal = await page.$('#payBatchModal .modal-content');
    await shot(page, 'pay-supplier-modal', { clip: await modal.boundingBox() });
    const resp = page.waitForResponse((r) => r.url().includes('/batch-payables/') && r.request().method() === 'POST');
    await page.click('#pay_batch_submit');
    const body = await (await resp).json();
    console.log(body.message);
    save({ supplier_payment: { payment_id: body.payment_id, journal_entry_id: body.journal_entry_id, balance: body.balance } });
    await delay(2500);

    await go(page, '/accounting/reports/aged-payables', 3000);
    await page.evaluate(() => document.querySelector('#batch-tab')?.click());
    await delay(1000);
    await shot(page, 'aged-payables-after-payment');

    const list = await api(page, 'GET', '/accounting/reports/batch-payables');
    console.log(JSON.stringify(list.data.filter((r) => r.batch_id === s.intake.gloves.batch_id)));
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e.message); process.exit(1); });
