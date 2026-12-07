/**
 * Act 4: St. Mary's Ward uses what it received.
 *  - Consumables tab of nurse billing: gloves + giving set + syringes on an admitted patient's bill
 *  - Drug chart: paracetamol given from ward stock, billed to the patient
 *  - Departmental (internal) use: gloves used for ward cleaning, not billed
 */
const { start, go, shot, delay, save, state, api, freshShift } = require('./lib');

const PATIENT = 99507; // admitted on St. Mary's Ward (anonymised)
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
  const s = state();
  const out = { patient_id: PATIENT, consumables: [], mar: null, internal: null };
  try {
    await freshShift(page, 2);
    if (process.argv[2] === '--shots-only') {
      Object.assign(out, state().ward_use || {});
      for (const [tab, sub, name] of [['billing', '#billing-consumables-tab', 'nurse-consumables-billed'], ['medication', null, 'nurse-drug-chart-ward-stock']]) {
        await openPatient(page, tab);
        if (sub) { await page.evaluate((sub) => document.querySelector(sub)?.click(), sub); await delay(2500); }
        await shot(page, name);
      }
      return;
    }
    {
    // ── Consumables ────────────────────────────────────────────
    await openPatient(page, 'billing');
    await page.evaluate(() => document.querySelector('#billing-consumables-tab')?.click());
    await delay(1500);
    await shot(page, 'nurse-consumables-tab');
    const ward = (k) => s.ward_batches?.[k];
    for (const [key, product, qty] of [['gloves', 530, 4], ['givingsets', 985, 1], ['syringes', 313, 3]]) {
      const r = await api(page, 'POST', '/nursing-workbench/add-consumable-bill', {
        patient_id: PATIENT, store_id: WARD, product_id: product, qty, batch_id: ward(key) || null,
      });
      console.log('consumable', key, r.message || r.success);
      out.consumables.push({ key, product, qty, request_id: r.request_id || r.data?.id || null });
    }
    await openPatient(page, 'billing');
    await page.evaluate(() => document.querySelector('#billing-consumables-tab')?.click());
    await delay(2500);
    await shot(page, 'nurse-consumables-billed');

    // ── Drug chart, ward stock ────────────────────────────────
    const now = new Date(Date.now() + 60 * 60 * 1000).toISOString().slice(0, 16).replace('T', ' ');
    const mar = await api(page, 'POST', `/patients/${PATIENT}/nurse-chart/medication/administer-direct`, {
      drug_source: 'ward_stock', product_id: 1075, store_id: WARD, qty: 2, bill_patient: 1,
      administered_at: now, administered_dose: '1 g (2 × 500 mg)', route: 'Oral', note: 'Fever 38.6 °C, ward stock',
    });
    console.log('mar', mar.message || mar.success);
    out.mar = { product: 1075, qty: 2 };
    save({ ward_use: out });
    await openPatient(page, 'medication');
    await shot(page, 'nurse-drug-chart-ward-stock');
    }

    // ── Departmental use ──────────────────────────────────────
    await go(page, '/inventory/requisitions/my-stock', 3500);
    await shot(page, 'my-stock-ward');
    const use = await api(page, 'POST', '/inventory/requisitions/my-stock/utilize', {
      store_id: WARD, product_id: 530, qty: 10, reason: 'Ward cleaning and dressing round', utilization_type: 'internal', is_billed: false, strategy: 'fifo', notes: 'Departmental use, St. Mary\'s Ward',
    });
    console.log('internal use', use.message || use.success);
    out.internal = { product: 530, qty: 10, id: use.utilization?.id || use.data?.id || null };
    await go(page, '/inventory/requisitions/my-stock', 3500);
    await shot(page, 'my-stock-after-use');
    save({ ward_use: out });
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e.message); process.exit(1); });
