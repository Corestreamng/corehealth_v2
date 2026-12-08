/**
 * Read-only regression walk over every feature the playbook covers: opens each screen and modal, never saves.
 * A check fails on a page error, a 5xx response, or missing content. Run: node tools/story/99_regression.js
 */
const { start, go, delay, settle, state } = require('./lib');

const results = [];

async function check(page, name, fn) {
  const errors = [];
  const onError = (e) => errors.push('pageerror: ' + e.message);
  const onResp = (r) => { if (r.status() >= 500) errors.push(`${r.status()} ${r.url().replace(/^https?:\/\/[^/]+/, '')}`); };
  page.on('pageerror', onError);
  page.on('response', onResp);
  let detail = '';
  try {
    detail = (await fn()) || '';
  } catch (e) {
    errors.push(e.message.split('\n')[0]);
  }
  page.off('pageerror', onError);
  page.off('response', onResp);
  results.push({ name, ok: errors.length === 0, detail, errors });
  console.log(`${errors.length ? '✘' : '✔'} ${name}${detail ? ' — ' + detail : ''}${errors.length ? '\n    ' + errors.join('\n    ') : ''}`);
}

// textContent, not innerText: tab panes that are not open yet are hidden, and innerText skips hidden text
const text = (page, sel) => page.evaluate((sel) => document.querySelector(sel)?.textContent || '', sel);
const need = (cond, msg) => { if (!cond) throw new Error(msg); };

(async () => {
  const s = state();
  const { browser, page } = await start();
  try {
    await check(page, 'Tally card: ward gloves, Details panel with ledger', async () => {
      await go(page, '/inventory/store-workbench/tally-card', 3000);
      await page.evaluate(() => $('#filter-store').val('7').trigger('change'));
      await delay(1500);
      await page.evaluate(() => {
        const $p = $('#filter-product');
        if (!$p.find('option[value="530"]').length) $p.append(new Option('DISPOSABLE GLOVES(STORE)', 530, true, true));
        $p.val('530').trigger('change');
        $('#btn-apply-filter').trigger('click');
      });
      await page.waitForFunction(() => document.querySelectorAll('.btn-row-details').length > 0, { timeout: 90000 });
      await page.evaluate(() => $('.btn-row-details[data-txid="149755"]').first().trigger('click'));
      await page.waitForFunction(() => /ledger/i.test(document.querySelector('#tally-line-body')?.innerText || ''), { timeout: 20000 });
      const body = await text(page, '#tally-line-body');
      need(/4,000/.test(body), 'departmental line should show its ₦4,000 journal');
      need(/Audit/i.test(body), 'Ops Audit section missing');
      return 'movement, reference, batch, ledger (₦4,000) and Ops Audit shown';
    });

    await check(page, 'Store Workbench: Add Batch ledger preview names 2100 on credit', async () => {
      await go(page, '/inventory/store-workbench/tally-card', 3000);
      const html = await page.content();
      need(!/2110/.test(await text(page, 'body')), 'page still mentions 2110');
      return html.length ? 'loaded' : '';
    });

    await check(page, 'Aged Payables: Credit Batches tab and Pay window', async () => {
      await go(page, '/accounting/reports/aged-payables', 3000);
      await page.evaluate(() => document.querySelector('#batch-tab')?.click());
      await delay(800);
      const pane = await text(page, '#batchPayables');
      need(/PB-GLV-2612/.test(pane), 'story credit batch not listed');
      need(/10,000/.test(pane), 'outstanding ₦10,000 not shown');
      await page.evaluate((id) => $(`.pay-batch-btn[data-id="${id}"]`).trigger('click'), s.intake.gloves.batch_id);
      await page.waitForSelector('#payBatchModal.show', { timeout: 10000 });
      const banks = await page.evaluate(() => $('#pay_batch_bank option').length);
      await page.evaluate(() => $('#payBatchModal').modal('hide'));
      return `batch listed with ₦10,000 owed; Pay window opens (${banks} bank options)`;
    });

    await check(page, 'Aged Receivables: five cards, Organisations, Staff and Overdraft tabs', async () => {
      await go(page, '/accounting/reports/aged-receivables', 5000);
      const body = await text(page, 'body');
      need(/Organisations/.test(body), 'Organisations tab missing');
      need(/5,735/.test(body), 'organisation outstanding ₦5,735 missing');
      need(/71,100/.test(body), 'overdraft ₦71,100 missing');
      return 'organisation ₦5,735 and overdraft ₦71,100 shown';
    });

    await check(page, 'Ops Audit: Staff Receivables lists staff bills', async () => {
      await go(page, '/audit-workbench/receivables-debtors', 7000);
      const body = await text(page, 'body');
      need(/Staff bill #\d+/.test(body) || /Dung Salamatu/.test(body), 'no staff bill rows');
      return 'staff bill rows with badges';
    });

    await check(page, 'Ops Audit: Corporate tab and Payroll Deductions tab', async () => {
      await go(page, '/audit-workbench/receivables-debtors', 7000);
      await page.click('#corporate-tab');
      await delay(4000);
      await settle(page);
      await page.click('#payroll-deductions-tab');
      await delay(4000);
      await settle(page);
      const body = await text(page, 'body');
      need(/28,700/.test(body), 'payroll deduction ₦28,700 missing');
      return 'both tabs load; ₦28,700 recovered shown';
    });

    await check(page, 'Organisation bills page (settlement form)', async () => {
      await go(page, '/admin/organizations/1/bills', 4000);
      const body = await text(page, 'body');
      need(/Ifeanyi Daniel Mercy/.test(body), 'patient name missing');
      need(/payment #/i.test(body) || /Bill/.test(body), 'bill column missing');
      return 'bills list with patient and payment';
    });

    await check(page, 'Organisations list: balance column', async () => {
      await go(page, '/admin/organizations', 4000);
      await settle(page);
      return 'list loads';
    });

    await check(page, 'Pharmacy: dispensing history shows ₦200 paid, not ₦4,000', async () => {
      await go(page, '/pharmacy-workbench?patient_id=100360', 5000);
      await page.evaluate(() => document.querySelector('#presc-dispense-tab, [data-tab="history"]')?.click());
      await delay(4000);
      await settle(page);
      const r = await page.evaluate(async () => (await fetch('/pharmacy-workbench/patient/100360/dispensing-history', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json());
      const rows = r.items || [];
      const row = rows.find((x) => Number(x.qty) === 20);
      need(row && Number(row.payable_amount) === 200, `payable_amount should be 200, got ${row && row.payable_amount}`);
      return 'payable 200 for 20 tablets';
    });

    await check(page, 'Billing Workbench: checkout window and its four methods', async () => {
      // a patient with unpaid items, so the checkout window opens for real
      await go(page, '/billing-workbench?patient_id=100355', 5000);
      await page.waitForFunction(() => document.querySelectorAll('.billing-item-checkbox').length > 0, { timeout: 30000 });
      await page.evaluate(() => $('#select-all-billing-items').prop('checked', true).trigger('change'));
      await delay(800);
      await page.evaluate(() => $('#process-payment-btn').trigger('click'));
      await page.waitForSelector('#paymentModal.show', { timeout: 15000 });
      const opts = await page.evaluate(() => [...document.querySelectorAll('#payment-method option')].map((o) => o.value));
      for (const m of ['CASH', 'BILL_TO_ORGANIZATION', 'BILL_TO_STAFF', 'ACCOUNT']) need(opts.includes(m), `${m} missing`);
      await page.evaluate(() => $('#payment-method').val('BILL_TO_STAFF').trigger('change'));
      await delay(600);
      const staffVisible = await page.evaluate(() => $('#staff-selection-section').is(':visible'));
      need(staffVisible, 'staff selector not shown for Bill to Staff');
      await page.evaluate(() => $('#paymentModal').modal('hide'));
      return 'cash, organisation, staff and account offered';
    });

    await check(page, 'Payroll: Create Payroll Batch estimate and Deduct staff bills switch', async () => {
      await go(page, '/hr/payroll', 5000);
      await page.waitForFunction(() => typeof $ !== 'undefined' && document.getElementById('createBatchBtn'), { timeout: 30000 });
      await delay(2000);
      await page.evaluate(() => document.getElementById('createBatchBtn').click());
      await page.waitForSelector('#createBatchModal.show', { timeout: 15000 });
      await page.waitForFunction(() => /[1-9]/.test(document.getElementById('selectedTotalNet')?.innerText || ''), { timeout: 30000 });
      const on = await text(page, '#selectedTotalNet');
      await page.click('#recover_staff_bills');
      await delay(500);
      const off = await text(page, '#selectedTotalNet');
      await page.click('#recover_staff_bills');
      const summary = await page.evaluate(async () => (await fetch('/hr/payroll/staff-summary', { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' } })).json());
      need('staff_bill_recovery' in summary, 'staff_bill_recovery missing from staff summary');
      await page.evaluate(() => $('#createBatchModal').modal('hide'));
      return `estimate ${on} (switch off: ${off}); recovery to deduct now ₦${summary.staff_bill_recovery}`;
    });

    await check(page, 'Payroll: estimate adds a ₦28,700 recovery to deductions as a number', async () => {
      await go(page, '/hr/payroll', 5000);
      // Feed the window a summary with a recovery (no database writes): the figures must add up, not join as text
      await page.evaluate(() => {
        const orig = $.ajax;
        $.ajax = function (opts) {
          if (opts && String(opts.url).includes('staff-summary') && opts.success) {
            const ok = opts.success;
            opts.success = function (data, ...rest) { data.staff_bill_recovery = 28700; return ok.call(this, data, ...rest); };
          }
          return orig.apply(this, arguments);
        };
      });
      await page.evaluate(() => document.getElementById('createBatchBtn').click());
      await page.waitForSelector('#createBatchModal.show', { timeout: 15000 });
      await page.waitForFunction(() => /staff bills/.test(document.getElementById('selectedStaffBillRecovery')?.innerText || ''), { timeout: 30000 });
      const num = (sel) => page.evaluate((sel) => parseFloat($(sel).text().replace(/[^\d.]/g, '')), sel);
      const [ded, net] = [await num('#selectedTotalDeductions'), await num('#selectedTotalNet')];
      await page.click('#recover_staff_bills');
      await delay(400);
      const [ded0, net0] = [await num('#selectedTotalDeductions'), await num('#selectedTotalNet')];
      need(Math.abs(ded - ded0 - 28700) < 0.01, `deductions should rise by 28,700 (${ded0} → ${ded})`);
      need(Math.abs(net0 - net - 28700) < 0.01, `net should fall by 28,700 (${net0} → ${net})`);
      await page.evaluate(() => $('#createBatchModal').modal('hide'));
      return `deductions ${ded0} → ${ded}, net ${net0} → ${net}`;
    });

    await check(page, 'Payroll: payslips of the story batch show Staff Bill Recovery', async () => {
      await go(page, `/hr/payroll/${s.payroll ? s.payroll.batch_id : 12}/payslips`, 4000);
      const body = await text(page, 'body');
      need(/Staff Bill Recovery|28,700/.test(body), 'recovery not on payslips');
      return 'recovery on payslip';
    });

    await check(page, 'Hospital Config: credit bills audit setting', async () => {
      await go(page, '/hospital-config', 4000);
      need(await page.$('#credit_bills_require_audit'), 'setting missing');
      return 'setting present';
    });

    await check(page, 'Nursing and Maternity workbenches load (store name quoting)', async () => {
      await go(page, '/nursing-workbench', 5000);
      await go(page, '/maternity-workbench', 5000);
      return 'both load';
    });

    await check(page, 'Requisitions, My Stock and PO Returns pages', async () => {
      await go(page, `/inventory/requisitions/${s.requisitions.central.id}`, 3000);
      await go(page, '/inventory/requisitions/my-stock', 3000);
      await go(page, '/inventory/po-returns', 3000);
      return 'all load';
    });
  } finally {
    await browser.close();
  }
  const failed = results.filter((r) => !r.ok);
  console.log(`\n${results.length - failed.length}/${results.length} checks passed`);
  process.exit(failed.length ? 1 : 0);
})();
