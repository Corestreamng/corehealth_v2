/** The same rules over the mobile API the staff app uses: refusals are JSON errors, imports accept a plain CSV, payroll refuses an empty custom selection. */
const fs = require('fs');
const B = process.env.APP_URL || 'http://127.0.0.1:8000';
const D = process.env.IMPORT_DIR || '/tmp/claude-1000/s/657099352241/scratchpad/imp';
let pass = 0, fail = 0;
const ok = (name, c, d = '') => { c ? pass++ : fail++; console.log(`${c ? '✔' : '✘'} ${name}${d ? ' — ' + d : ''}`); };
(async () => {
  const l = await (await fetch(`${B}/api/mobile/staff/login`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ email: 'sysadmin@mail.com', password: '123456' }) })).json();
  const H = { Authorization: `Bearer ${l.token || l.data?.token}`, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  const call = async (m, u, body, form) => { const r = await fetch(`${B}/api/mobile/hr/${u}`, { method: m, headers: form ? H : { ...H, 'Content-Type': 'application/json' }, body: form || (body ? JSON.stringify(body) : undefined) }); let j = null; try { j = await r.json(); } catch (e) {} return { s: r.status, j }; };
  const st = require('../lib').state();
  let r = await call('POST', `suspensions/${st.hrDiscipline.suspension}/lift`, { notes: 'again' });
  ok('Mobile: lifting a lifted suspension → 422 with message', r.s === 422 && /already/.test(r.j?.message || ''), `${r.s} ${r.j?.message}`);
  r = await call('POST', `leave-requests/${st.hrLeave.request}/hr-approve`, { comments: 'x' });
  ok('Mobile: approving a recalled request → error JSON (not success)', r.s >= 400 || r.j?.success === false, `${r.s} ${JSON.stringify(r.j).slice(0, 120)}`);
  r = await call('POST', 'payroll', { pay_period: '2027-04', work_period_start: '2027-04-01', work_period_end: '2027-04-30', selection_mode: 'custom' });
  ok('Mobile: payroll custom selection with nobody → 422', r.s === 422, `${r.s} ${JSON.stringify(r.j?.errors)}`);
  r = await call('POST', `payroll/${st.hrPayroll.batch}/approve`, {});
  ok('Mobile: approving a paid batch → 422', r.s === 422, `${r.s} ${r.j?.message}`);
  const fd = new FormData(); fd.append('mode', 'update'); fd.append('file', new Blob([fs.readFileSync(`${D}/update_missing.csv`)], { type: 'text/csv' }), 'update_missing.csv');
  r = await call('POST', 'master-import/import', null, fd);
  ok('Mobile: master import accepts a CSV and reports the unknown staff', r.s === 200 && /not found/i.test(JSON.stringify(r.j)), `${r.s} ${JSON.stringify(r.j).slice(0, 140)}`);
  const fd2 = new FormData(); fd2.append('file', new Blob(['hello'], { type: 'text/plain' }), 'bad.txt');
  r = await call('POST', 'qualifications/import', null, fd2);
  ok('Mobile: qualification import refuses a .txt', r.s === 422, `${r.s} ${JSON.stringify(r.j?.errors)}`);
  r = await call('GET', 'payroll/staff-summary');
  ok('Mobile: payroll staff summary (estimate) is available', r.s === 200 && r.j?.staff_bill_recovery !== undefined, `${r.s} keys ${Object.keys(r.j || {}).join(',')}`);
  console.log(`\n${pass} passed, ${fail} failed`);
})();
