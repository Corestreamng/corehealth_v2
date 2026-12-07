/**
 * Act 5: Pharmacy prescribes and bills, Billing collects four ways, Pharmacy dispenses from the story's batch.
 *  cash          Uche Yusuf         paracetamol × 20
 *  organisation  Ifeanyi Daniel     the ward bill (consumables + drug-chart dose) → Apollos Technologies
 *  staff         Obi Sunday         paracetamol × 100 → Dung Salamatu (recovered from salary in Act 7)
 *  overdraft     Lawal Esther       paracetamol × 50 → patient account goes negative
 * Usage: node tools/story/05_pharmacy_billing.js [--only=<key>]
 */
const { start, go, shot, delay, save, state, api, billingShift } = require('./lib');

const PHARMACY = 2;
const PARACETAMOL = 1075;
const CASES = [
  { key: 'cash', patient: 100360, user: 106160, qty: 20, method: 'CASH' },
  { key: 'organisation', patient: 99507, user: 105213, method: 'BILL_TO_ORGANIZATION', organization: 1, wardBill: true },
  { key: 'staff', patient: 28647, user: 33126, qty: 100, method: 'BILL_TO_STAFF', staffUser: 61591 },
  { key: 'overdraft', patient: 10002, user: 14481, qty: 50, method: 'ACCOUNT' },
];

async function payInBilling(page, c) {
  await go(page, `/billing-workbench?patient_id=${c.patient}`, 5000);
  await page.waitForFunction(() => document.querySelectorAll('.billing-item-checkbox').length > 0, { timeout: 30000 }).catch(() => {});
  await delay(1000);
  await page.evaluate(() => $('#select-all-billing-items').prop('checked', true).trigger('change'));
  await delay(800);
  await shot(page, `billing-${c.key}-items`);
  await page.evaluate(() => $('#process-payment-btn').prop('disabled', false).trigger('click'));
  await delay(1500);
  await page.evaluate((c) => {
    $('#payment-method').val(c.method).trigger('change');
  }, c);
  await delay(1000);
  await page.evaluate((c) => {
    if (c.staffUser) {
      const $s = $('#payment-staff-id');
      if (!$s.find(`option[value="${c.staffUser}"]`).length) $s.append(new Option('Dung Salamatu', c.staffUser, true, true));
      $s.val(String(c.staffUser)).trigger('change');
    }
    if (c.organization) $('#payment-organization-id').val(String(c.organization)).trigger('change');
    $('#payment-reference').val(`PLAYBOOK-${c.key.toUpperCase()}`);
  }, c);
  await delay(1200);
  const modal = await page.$('#paymentModal .modal-content');
  await shot(page, `billing-${c.key}-modal`, modal ? { clip: await modal.boundingBox() } : {});
  const resp = page.waitForResponse((r) => r.url().includes('/billing-workbench/process-payment'), { timeout: 30000 });
  await page.click('#confirm-payment-btn');
  const r = await resp;
  const body = await r.json().catch(() => ({}));
  console.log(c.key, r.status(), body.message || '', body.payment_id || body.payment?.id || '');
  if (r.status() >= 400) throw new Error(`${c.key} payment failed: ${JSON.stringify(body).slice(0, 300)}`);
  await delay(2500);
  return body;
}

(async () => {
  const only = (process.argv.find((a) => a.startsWith('--only=')) || '').split('=')[1];
  const { browser, page } = await start();
  const out = state().billing || {};
  try {
    await billingShift(page);
    await go(page, '/pharmacy-workbench', 3000);
    for (const c of CASES.filter((x) => !only || x.key === only)) {
      const rec = { patient_id: c.patient, method: c.method };
      if (!c.wardBill) {
        const created = await api(page, 'POST', '/pharmacy-workbench/create-request', {
          patient_id: c.patient, products: [{ product_id: String(PARACETAMOL), qty: c.qty, dose: '1 g every 8 hours for 3 days' }],
        });
        const reqId = (created.requests || [])[0]?.id ?? (created.requests || [])[0];
        rec.product_request_id = reqId;
        await api(page, 'POST', '/pharmacy-workbench/bill', { prescription_ids: [reqId], patient_user_id: c.user, patient_id: c.patient });
        console.log(c.key, 'prescribed and billed, request', reqId);
        await go(page, `/pharmacy-workbench?patient_id=${c.patient}`, 5000);
        await page.evaluate(() => document.querySelector('#presc-pending-tab')?.click());
        await delay(2500);
        await shot(page, `pharmacy-${c.key}-billed`);
      }

      const paid = await payInBilling(page, c);
      rec.payment = paid.payment_id || paid.payment?.id || null;

      if (!c.wardBill) {
        const disp = await api(page, 'POST', '/pharmacy-workbench/dispense-with-batch', {
          product_request_ids: [rec.product_request_id], store_id: PHARMACY,
          batch_selections: [{ product_request_id: rec.product_request_id, batch_id: state().intake.paracetamol.batch_id }],
        });
        console.log(c.key, 'dispensed:', disp.message || disp.success);
        await go(page, `/pharmacy-workbench?patient_id=${c.patient}`, 5000);
        await page.evaluate(() => document.querySelector('#presc-dispense-tab, [data-tab="history"]')?.click());
        await delay(2500);
        await shot(page, `pharmacy-${c.key}-dispensed`);
      }
      out[c.key] = rec;
      save({ billing: out });
    }
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e.message); process.exit(1); });
