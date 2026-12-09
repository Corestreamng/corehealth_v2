/** Opens each page's add/new modal in the browser: dropdowns must have options, an empty submit must show errors on screen. */
const { start, go, delay, BASE } = require('../lib');
const { check } = require('./lib_hr');
const PAGES = ['/hr/leave-requests', '/hr/leave-types', '/hr/leave-balances', '/hr/disciplinary', '/hr/follow-ups', '/hr/suspensions', '/hr/terminations', '/hr/promotions',
  '/hr/qualifications', '/hr/trainings', '/hr/medical-exams', '/hr/payroll', '/hr/pay-heads', '/hr/salary-profiles', '/hr/cadres', '/hr/grade-levels', '/hr/units', '/hr/master-import', '/hr/ess/my-leave'];
const ADD = /^\s*(\+?\s*)?(add|new|create|issue|record|request|import|initialize|adjust|apply|log)\b/i;

(async () => {
  const { browser, page } = await start();
  const errors = [];
  page.on('pageerror', (e) => errors.push(e.message.split('\n')[0]));
  page.on('response', (r) => { if (r.status() >= 500) errors.push(`${r.status()} ${r.url().replace(BASE, '')}`); });
  for (const p of PAGES) {
    await go(page, p, 2500);
    const btns = await page.evaluate((src) => {
      const re = new RegExp(src, 'i');
      return [...document.querySelectorAll('button,a.btn,a')].filter((b) => b.offsetParent !== null && re.test((b.innerText || '').trim()) && !b.closest('.modal') && !b.closest('table') && (b.tagName === 'BUTTON' || !b.getAttribute('href') || b.getAttribute('href') === '#' || b.dataset.toggle) && !/export|download|template/i.test(b.innerText)).map((b, i) => ({ i, text: b.innerText.trim().replace(/\s+/g, ' ').slice(0, 30), id: b.id }));
    }, ADD.source);
    if (!btns.length) { console.log(`– ${p}: no add button visible`); continue; }
    for (const b of btns.slice(0, 3)) {
     try {
      errors.length = 0;
      const opened = await page.evaluate((src, text) => {
        const re = new RegExp(src, 'i');
        const el = [...document.querySelectorAll('button,a.btn,a')].find((x) => x.offsetParent !== null && re.test((x.innerText || '').trim()) && x.innerText.trim().replace(/\s+/g, ' ').slice(0, 30) === text && !x.closest('.modal') && !x.closest('table'));
        if (!el) return false; el.click(); return true;
      }, ADD.source, b.text);
      await delay(1800);
      const m = await page.evaluate(() => {
        const modal = [...document.querySelectorAll('.modal')].find((x) => x.classList.contains('show') || getComputedStyle(x).display === 'block');
        if (!modal) return null;
        const sels = [...modal.querySelectorAll('select')].filter((s) => !s.disabled && s.offsetParent !== null || s.className.includes('select2'));
        return { id: modal.id, title: (modal.querySelector('.modal-title')?.innerText || '').trim(), empty: sels.filter((s) => s.options.length <= 1).map((s) => s.id || s.name), total: sels.length, req: modal.querySelectorAll('[required]').length };
      });
      if (!m) { check(`${p} [${b.text}] opens a modal`, true, 'no modal (navigates or inline)'); await go(page, p, 1000); continue; }
      const bad = m.empty.length;
      // empty submit
      const shown = await page.evaluate(async () => {
        const modal = [...document.querySelectorAll('.modal')].find((x) => x.classList.contains('show') || getComputedStyle(x).display === 'block');
        modal.querySelectorAll('[required]').forEach((e) => e.removeAttribute('required')); // let the server answer, as with a stale browser
        const btn = [...modal.querySelectorAll('.modal-footer button, button[type=submit]')].find((x) => /save|submit|create|add|issue|record|import|apply|send|initialize|adjust/i.test(x.innerText) && !/cancel|close/i.test(x.innerText));
        if (!btn) return { clicked: false };
        btn.click();
        await new Promise((r) => setTimeout(r, 2500));
        const toast = [...document.querySelectorAll('.toast, .toast-message, .swal2-popup, .alert-danger, .invalid-feedback, .is-invalid, .text-danger')].filter((e) => e.offsetParent !== null).map((e) => (e.innerText || e.className).trim().slice(0, 80)).filter(Boolean);
        return { clicked: true, toast: toast.slice(0, 3) };
      });
      const detail = `modal "${m.title}" selects ${m.total}${bad ? ' EMPTY: ' + m.empty.join(',') : ''}; empty submit → ${shown.clicked ? (shown.toast.length ? shown.toast.join(' | ') : 'NOTHING SHOWN') : 'no submit button'}${errors.length ? ' ERR ' + errors.join(';') : ''}`;
      check(`${p} [${b.text}]`, !bad && shown.clicked && shown.toast.length > 0 && !errors.length, detail);
      await go(page, p, 800);
     } catch (e) { check(`${p} [${b.text}]`, false, 'script: ' + e.message.split('\n')[0]); await go(page, p, 800); }
    }
  }
  await browser.close();
})();
