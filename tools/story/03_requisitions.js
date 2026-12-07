/**
 * Act 3: St. Mary's Ward requests stock from the Central Store and drugs from the Pharmacy;
 * each request is approved and fulfilled from the story's batches.
 */
const { start, go, shot, delay, save, state, api } = require('./lib');

const WARD = 7; // St. Mary's Ward - SMW - Ward 1 Store
const REQS = [
  { key: 'central', from: 3, notes: 'Weekly ward top-up', items: [['gloves', 530, 60], ['syringes', 313, 100], ['givingsets', 985, 20]] },
  { key: 'pharmacy', from: 2, notes: 'Ward stock of paracetamol for the drug chart', items: [['paracetamol', 1075, 200]] },
];

(async () => {
  const { browser, page } = await start();
  const s = state();
  const out = {};
  try {
    await go(page, '/inventory/requisitions/create', 3000);
    await shot(page, 'requisition-create');
    for (const r of REQS) {
      const created = await api(page, 'POST', '/inventory/requisitions', {
        from_store_id: r.from, to_store_id: WARD, request_notes: r.notes,
        items: r.items.map(([, product, qty]) => ({ product_id: product, requested_qty: qty })),
      });
      const req = created.requisition || created.data || created;
      const id = req.id;
      console.log(r.key, 'created', id, created.message || '');
      await go(page, `/inventory/requisitions/${id}`, 2500);
      await shot(page, `requisition-${r.key}-pending`);

      const approved = await api(page, 'POST', `/inventory/requisitions/${id}/approve`, { notes: 'Approved for the ward' });
      console.log(r.key, approved.message);

      const avail = await api(page, 'GET', `/inventory/requisitions/${id}/available-batches`);
      const items = avail.items.map((it) => {
        const story = r.items.find(([, product]) => product === it.product_id);
        const batchId = s.intake[story[0]].batch_id;
        return { requisition_item_id: it.id, product_id: it.product_id, batches: { [batchId]: story[2] } };
      });
      const fulfilled = await api(page, 'POST', `/inventory/requisitions/${id}/fulfill`, { items });
      console.log(r.key, fulfilled.message);
      await go(page, `/inventory/requisitions/${id}`, 2500);
      await shot(page, `requisition-${r.key}-fulfilled`);
      out[r.key] = { id, number: req.requisition_number || null };
    }
    save({ requisitions: out, ward_store: WARD });
  } finally {
    await browser.close();
  }
})().catch((e) => { console.error(e.message); process.exit(1); });
