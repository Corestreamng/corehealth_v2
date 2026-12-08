/**
 * End to end in the browser, with real saves: Bill to Staff at checkout → the staff bill waits for Ops Audit →
 * the auditor stamps it → the Create Payroll Batch estimate deducts it. Stops before creating a batch.
 * Usage: node tools/story/98_staff_bill_e2e.js <patient_id> <staff_user_id>
 */
const { execSync } = require('child_process');
const { start, go, delay, api, billingShift } = require('./lib');

const [patientId, staffUserId] = process.argv.slice(2).map(Number);
const sql = (q) => execSync(`mysql -N _corehealth_db_v2_ola -e ${JSON.stringify(q)}`).toString().trim();
const step = (ok, msg) => { console.log(`${ok ? '✔' : '✘'} ${msg}`); if (!ok) process.exitCode = 1; return ok; };

(async () => {
  if (!patientId || !staffUserId) throw new Error('usage: 98_staff_bill_e2e.js <patient_id> <staff_user_id>');
  const { browser, page } = await start();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message));
  page.on('response', (r) => { if (r.status() >= 500) errors.push(`${r.status()} ${r.url()}`); });
  try {
    // 1. Cashier: Bill to Staff
    await billingShift(page);
    await go(page, `/billing-workbench?patient_id=${patientId}`, 5000);
    await page.waitForFunction(() => document.querySelectorAll('.billing-item-checkbox').length > 0, { timeout: 30000 });
    await page.evaluate(() => $('#select-all-billing-items').prop('checked', true).trigger('change'));
    await delay(800);
    await page.evaluate(() => $('#process-payment-btn').trigger('click'));
    await page.waitForSelector('#paymentModal.show', { timeout: 15000 });
    await page.evaluate(() => $('#payment-method').val('BILL_TO_STAFF').trigger('change'));
    await delay(800);
    await page.evaluate((id) => {
      const $s = $('#payment-staff-id');
      if (!$s.find(`option[value="${id}"]`).length) $s.append(new Option('Staff', id, true, true));
      $s.val(String(id)).trigger('change');
      $('#payment-reference').val('REGRESSION-E2E');
    }, staffUserId);
    await delay(800);
    const resp = page.waitForResponse((r) => r.url().includes('/billing-workbench/process-payment'), { timeout: 30000 });
    await page.click('#confirm-payment-btn');
    const r = await resp;
    const body = await r.json().catch(() => ({}));
    const paymentId = body.payment_id || body.payment?.id;
    step(r.status() === 200 && paymentId, `checkout Bill to Staff → payment ${paymentId} (${r.status()})`);

    const [billId, amount, status] = sql(`select id, total_amount, status from staff_bills where payment_id=${paymentId}`).split('\t');
    step(billId && status === 'pending_audit', `staff bill #${billId} ₦${amount} created, status ${status}`);
    const je = sql(`select e.id, e.description, sum(l.debit) from journal_entries e join journal_entry_lines l on l.journal_entry_id=e.id join accounts a on a.id=l.account_id where e.reference_type like '%Payment' and e.reference_id=${paymentId} and e.status='posted' and a.code='1130' group by e.id`);
    step(/Billed to Staff/.test(je), `journal DR 1130: ${je.split('\t')[0]} names the staff member (${je.split('\t')[2]})`);

    // 2. Payroll must not deduct it yet
    await go(page, '/hr/payroll', 3000);
    const before = await api(page, 'GET', '/hr/payroll/staff-summary');
    step(Number(before.staff_bill_recovery) === 0, `before audit the estimate recovers ₦${before.staff_bill_recovery}`);

    // 3. Auditor stamps it
    await go(page, '/audit-workbench/receivables-debtors', 7000);
    const needle = `Staff bill #${billId}`;
    await page.waitForFunction((n) => [...document.querySelectorAll('#table-staff-receivables tbody tr')].some((tr) => tr.innerText.includes(n)), { timeout: 30000 }, needle);
    const rowText = await page.evaluate((n) => [...document.querySelectorAll('#table-staff-receivables tbody tr')].find((tr) => tr.innerText.includes(n)).innerText, needle);
    step(/awaiting audit/i.test(rowText), `Ops Audit lists ${needle} as Awaiting audit`);
    await page.evaluate((n) => [...document.querySelectorAll('#table-staff-receivables tbody tr')].find((tr) => tr.innerText.includes(n)).querySelector('.audit-tick-btn').click(), needle);
    await page.waitForSelector('#universalStampModal.show', { timeout: 10000 });
    await page.click('#stamp_confirm_check');
    const sresp = page.waitForResponse((x) => x.url().includes('/audit/mark/stamp'), { timeout: 20000 });
    await page.click('#btnSubmitUniversalStamp');
    step((await sresp).status() === 200, 'stamped');
    await delay(2500);
    step(sql(`select status from staff_bills where id=${billId}`) === 'pending', `bill #${billId} released to receivable`);

    // 4. Payroll estimate now deducts it (capped at the staff member's net pay)
    await go(page, '/hr/payroll', 5000);
    await page.evaluate(() => document.getElementById('createBatchBtn').click());
    await page.waitForSelector('#createBatchModal.show', { timeout: 15000 });
    await page.waitForFunction(() => /staff bills/.test(document.getElementById('selectedStaffBillRecovery')?.innerText || ''), { timeout: 30000 });
    const num = (sel) => page.evaluate((sel) => parseFloat($(sel).text().replace(/[^\d.]/g, '')), sel);
    const onDed = await num('#selectedTotalDeductions'); const onNet = await num('#selectedTotalNet');
    const note = await page.evaluate(() => $('#selectedStaffBillRecovery').text());
    await page.click('#recover_staff_bills');
    await delay(400);
    const offDed = await num('#selectedTotalDeductions'); const offNet = await num('#selectedTotalNet');
    const diff = Math.round((offNet - onNet) * 100) / 100;
    step(Math.abs(diff - Number(amount)) < 0.01 && Math.abs(onDed - offDed - diff) < 0.01,
      `estimate: "${note}", net ${offNet} → ${onNet}, deductions ${offDed} → ${onDed}`);
    await page.evaluate(() => $('#createBatchModal').modal('hide'));

    step(errors.length === 0, `no page errors or 5xx responses${errors.length ? ': ' + errors.join('; ') : ''}`);
    console.log(JSON.stringify({ paymentId, billId, amount }));
  } finally {
    await browser.close();
  }
})();
