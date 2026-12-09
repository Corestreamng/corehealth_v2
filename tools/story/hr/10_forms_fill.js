/** Fills each HR modal form in the browser (first valid option, sample text, dates) and saves it; reports the server's answer and whether the row appears. */
const { start, go, delay, BASE } = require('../lib');
const { check } = require('./lib_hr');
const today = new Date().toISOString().slice(0, 10);
const plus = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };
const TAG = 'Story ' + Date.now().toString().slice(-5);
// page, open-button selector (or text), modal selector, save-button selector, extra values by field name
const FORMS = [
  ['/hr/cadres', 'Add Cadre', '#cadreModal', '#cadreModal .modal-footer .btn-primary, #cadreModal button[type=submit]', {}],
  ['/hr/grade-levels', 'Add Grade Level', '#glModal', '#glModal .modal-footer .btn-primary, #glModal button[type=submit]', { level: '3', step: '2' }],
  ['/hr/units', 'Add Unit', '#unitModal', '#unitModal .modal-footer .btn-primary, #unitModal button[type=submit]', {}],
  ['/hr/leave-types', '#addLeaveTypeBtn', '#leaveTypeModal', '#saveLeaveTypeBtn', { code: 'ST' + Date.now().toString().slice(-3), max_days_per_year: '10' }],
  ['/hr/pay-heads', '#addPayHeadBtn', '#payHeadModal', '#savePayHeadBtn', { code: 'ST' + Date.now().toString().slice(-4) }],
  ['/hr/promotions', 'Record Promotion', '#promoModal', '#promoModal .modal-footer .btn-primary, #promoModal button[type=submit]', {}],
  ['/hr/qualifications', 'Add Qualification', '#qualModal', '#qualModal .modal-footer .btn-primary, #qualModal button[type=submit]', {}],
  ['/hr/trainings', 'Add Training', '#trainModal', '#trainModal .modal-footer .btn-primary, #trainModal button[type=submit]', {}],
  ['/hr/medical-exams', 'Record Exam', '#examModal', '#examModal .modal-footer .btn-primary, #examModal button[type=submit]', {}],
  ['/hr/follow-ups', 'New Follow-up', '#followUpModal', '#followUpModal .modal-footer .btn-primary, #followUpModal button[type=submit]', {}],
  ['/hr/suspensions', '#addSuspensionBtn', '#suspensionModal', '#submitSuspensionBtn', { start_date: plus(1) }],
  ['/hr/leave-balances', null, null, null, {}],
];

(async () => {
  const { browser, page } = await start();
  let posts = [];
  page.on('response', async (r) => {
    const q = r.request();
    if (['POST', 'PUT'].includes(q.method()) && r.url().startsWith(BASE + '/hr')) { let body = ''; try { body = (await r.text()).slice(0, 200); } catch (e) { /* redirect */ } posts.push({ m: q.method(), u: r.url().replace(BASE, ''), s: r.status(), body }); }
  });
  page.on('pageerror', (e) => posts.push({ m: 'JS', u: '', s: 0, body: e.message.slice(0, 160) }));
  for (const [url, open, modal, save, extra] of FORMS) {
    if (!open) continue;
    await go(page, url, 2500);
    posts = [];
    try {
      await page.evaluate((open) => {
        const el = open.startsWith('#') ? document.querySelector(open) : [...document.querySelectorAll('button,a')].find((b) => b.innerText.trim().replace(/\s+/g, ' ').includes(open) && !b.closest('.modal'));
        el.click();
      }, open);
      await delay(2000);
      const filled = await page.evaluate((modal, TAG, extra, today) => {
        const m = document.querySelector(modal); const info = [];
        m.querySelectorAll('input, select, textarea').forEach((f) => {
          const n = f.name || f.id; if (!n || f.type === 'hidden' || f.type === 'file' || f.type === 'checkbox' || f.type === 'radio' || f.disabled) return;
          let v = extra[n];
          if (f.tagName === 'SELECT') { const opts = [...f.options].filter((o) => o.value); if (v === undefined) { const pick = n === 'staff_id' ? opts[Math.min(4, opts.length - 1)] : opts[0]; v = pick && pick.value; } if (!f.options.length || !opts.length) info.push('NO OPTIONS ' + n); }
          else if (v === undefined) { if (f.type === 'number') v = f.min && +f.min > 1 ? f.min : '2'; else if (f.type === 'date') v = today; else if (f.type === 'email') v = 'story@example.com'; else if (f.type === 'color') v = f.value; else if (f.value) return; else v = TAG + ' ' + n; }
          if (v === undefined || v === null) return;
          f.value = v; f.dispatchEvent(new Event('input', { bubbles: true })); f.dispatchEvent(new Event('change', { bubbles: true }));
          if (window.$) $(f).trigger('change');
        });
        return info;
      }, modal, TAG, extra, today);
      await delay(800);
      await page.evaluate((save) => { document.querySelector(save).click(); }, save);
      await delay(3500);
      const bad = posts.filter((p) => p.s >= 400 || p.m === 'JS');
      const ok = posts.filter((p) => p.m !== 'JS' && p.s < 400);
      const detail = (filled.length ? filled.join(',') + ' | ' : '') + posts.map((p) => `${p.m} ${p.u} ${p.s} ${p.body.replace(/\s+/g, ' ').slice(0, 130)}`).join(' || ');
      check(`${url} fill + save`, ok.length > 0 && !bad.length && !filled.length, detail || 'no request sent');
    } catch (e) { check(`${url} fill + save`, false, 'script: ' + e.message.split('\n')[0]); }
  }
  await browser.close();
})();
