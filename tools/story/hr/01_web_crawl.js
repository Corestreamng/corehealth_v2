/**
 * HR web crawl: opens every HR page, every DataTable and every "add/new" modal; reports page errors, 4xx/5xx
 * responses, failing DataTables, dropdowns that loaded no options and downloads that fail.
 * Run: node tools/story/hr/01_web_crawl.js
 */
const { start, go, delay, BASE } = require('../lib');
const fs = require('fs');

const PAGES = ['/hr/workbench', '/hr/staff-registry', '/hr/leave-requests', '/hr/leave-balances', '/hr/leave-calendar', '/hr/leave-types',
  '/hr/disciplinary', '/hr/follow-ups', '/hr/suspensions', '/hr/terminations', '/hr/promotions', '/hr/qualifications', '/hr/trainings',
  '/hr/medical-exams', '/hr/payroll', '/hr/pay-heads', '/hr/salary-profiles', '/hr/cadres', '/hr/grade-levels', '/hr/units', '/hr/reports',
  '/hr/master-import', '/hr/tracking/calendar', '/hr/ess', '/hr/ess/my-leave', '/hr/ess/my-profile', '/hr/ess/my-payslips',
  '/hr/ess/my-disciplinary', '/hr/ess/my-calendar', '/hr/ess/team-approvals', '/hr/ess/team-calendar',
  '/hr/leave-requests/create', '/hr/disciplinary/create', '/hr/suspensions/create', '/hr/terminations/create', '/hr/leave-types/create',
  '/hr/pay-heads/create', '/hr/salary-profiles/create', '/hr/payroll/create', '/hr/ess/my-leave/request'];
const DOWNLOADS = ['/hr/master-import/template', '/hr/qualifications/import-template', '/hr/trainings/import-template', '/hr/staff-registry/export'];

const findings = [];
const note = (kind, where, msg) => { findings.push({ kind, where, msg }); console.log(`✘ [${kind}] ${where}: ${msg}`); };

(async () => {
  const { browser, page } = await start(process.env.HR_EMAIL ? { email: process.env.HR_EMAIL, password: process.env.HR_PASSWORD } : {});
  let current = '';
  page.on('pageerror', (e) => note('js-error', current, e.message.split('\n')[0]));
  page.on('response', (r) => {
    const s = r.status();
    const u = r.url().replace(BASE, '');
    if (s >= 400 && !/favicon|\.map$/.test(u)) note(`http-${s}`, current, `${r.request().method()} ${u}`);
  });
  page.on('console', (m) => { if (m.type() === 'error' && !/Failed to load resource/.test(m.text())) note('console', current, m.text().slice(0, 200)); });

  for (const p of PAGES) {
    current = p;
    await go(page, p, 2500);
    const info = await page.evaluate(() => {
      const t = document.body.innerText;
      return {
        title: document.title, h: (document.querySelector('h1,h2,h3,.page-title')?.innerText || '').slice(0, 60),
        error: /Whoops|Server Error|Undefined (variable|index|array key)|Call to|SQLSTATE|ErrorException|Page Not Found|403|Forbidden/.test(t.slice(0, 3000)) ? t.slice(0, 200) : '',
        tables: [...document.querySelectorAll('table.dataTable, table')].length,
        dtWarn: [...document.querySelectorAll('.dataTables_empty')].map((e) => e.innerText).slice(0, 2),
        selects: [...document.querySelectorAll('select')].filter((s) => s.offsetParent !== null && s.options.length <= 1 && !s.multiple).map((s) => s.id || s.name),
      };
    });
    if (info.error) note('page-body', p, info.error.replace(/\s+/g, ' '));
    if (info.selects.length) note('empty-select', p, info.selects.join(', '));
    console.log(`✔ ${p} — ${info.h || info.title} (tables ${info.tables}${info.dtWarn.length ? ', empty: ' + info.dtWarn[0] : ''})`);
    // open each modal trigger on the page and check the dropdowns inside
    const triggers = await page.evaluate(() => [...document.querySelectorAll('[data-toggle="modal"],[data-bs-toggle="modal"]')].map((e) => e.getAttribute('data-target') || e.getAttribute('data-bs-target')).filter((v, i, a) => v && a.indexOf(v) === i));
    for (const t of triggers) {
      const res = await page.evaluate((t) => {
        const m = document.querySelector(t);
        if (!m) return null;
        try { $(m).modal('show'); } catch (e) { return { err: e.message }; }
        return { id: t };
      }, t).catch(() => null);
      if (!res) continue;
      await delay(1500);
      const modal = await page.evaluate((t) => {
        const m = document.querySelector(t);
        return {
          empty: [...m.querySelectorAll('select')].filter((s) => !s.multiple && s.options.length <= 1 && !s.disabled && !/search|filter/.test(s.id)).map((s) => s.id || s.name),
          required: m.querySelectorAll('[required]').length,
        };
      }, t);
      if (modal.empty.length) note('empty-select', `${p} ${t}`, modal.empty.join(', '));
      await page.evaluate((t) => { try { $(t).modal('hide'); } catch (e) {} }, t);
      await delay(400);
    }
  }

  for (const d of DOWNLOADS) {
    current = d;
    const r = await page.evaluate(async (d) => { const x = await fetch(d, { credentials: 'same-origin' }); const b = await x.blob(); return { s: x.status, type: x.headers.get('content-type'), size: b.size, cd: x.headers.get('content-disposition') }; }, d);
    if (r.s >= 400 || r.size < 50) note('download', d, JSON.stringify(r)); else console.log(`✔ download ${d} ${r.s} ${r.type} ${r.size}B`);
  }
  fs.writeFileSync(require('path').join(__dirname, 'web_crawl_findings.json'), JSON.stringify(findings, null, 1));
  console.log(`\n${findings.length} findings`);
  await browser.close();
})();
