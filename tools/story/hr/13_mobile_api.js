/**
 * What the staff app calls: every mobile HR list / lookup with a real staff token (sysadmin), and the form posts it sends.
 * Each GET must answer 200 JSON (DataTables lists as {data: []}). Run: node tools/story/hr/13_mobile_api.js
 */
const B = process.env.APP_URL || 'http://127.0.0.1:8000';
const fs = require('fs');
const routes = JSON.parse(fs.readFileSync(process.env.ROUTES_JSON, 'utf8')).filter((r) => r.uri.startsWith('api/mobile/hr') && r.method.startsWith('GET'));
let ok = 0; const bad = [];
(async () => {
  const j = (r) => r.json().catch(() => null);
  const login = await fetch(`${B}/api/mobile/staff/login`, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json' }, body: JSON.stringify({ email: 'sysadmin@mail.com', password: '123456', device_name: 'story' }) });
  const lj = await j(login); const token = lj?.token || lj?.data?.token;
  if (!token) { console.log('login failed', login.status, JSON.stringify(lj).slice(0, 200)); return; }
  const H = { Authorization: `Bearer ${token}`, Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
  const DT = 'draw=1&start=0&length=10&search%5Bvalue%5D=&search%5Bregex%5D=false&columns%5B0%5D%5Bdata%5D=id&columns%5B0%5D%5Bsearchable%5D=true&columns%5B0%5D%5Borderable%5D=true&order%5B0%5D%5Bcolumn%5D=0&order%5B0%5D%5Bdir%5D=desc';
  const ids = { '{staff}': 6, '{leaveRequest}': 13, '{leave_type}': 1, '{pay_head}': 1, '{salaryProfile}': 1, '{payrollBatch}': 15, '{disciplinaryQuery}': 12, '{suspension}': 5, '{termination}': 3, '{promotion}': 1, '{payrollItem}': 1 };
  for (const r of routes) {
    let u = r.uri;
    for (const [k, v] of Object.entries(ids)) u = u.replace(k, v);
    if (/\{/.test(u)) { console.log('– skip', r.uri); continue; }
    const q = /events|heatmap|stats|conflicts|on-leave|summary/.test(u) ? 'start=2026-12-01&end=2027-01-31&start_date=2026-12-01&end_date=2027-01-31&year=2026&month=12' : '';
    const url = `${B}/${u}?${DT}&${q}`;
    const t0 = Date.now();
    const res = await fetch(url, { headers: H });
    const ct = res.headers.get('content-type') || '';
    const body = await res.text();
    const isJson = /json/.test(ct);
    const download = /csv|pdf|html|octet/.test(ct) && res.status === 200;
    const good = res.status === 200 && (isJson || download);
    if (good) ok++; else bad.push([u, res.status, ct.slice(0, 30), body.replace(/\s+/g, ' ').slice(0, 160)]);
    if (!good) console.log(`✘ ${res.status} ${u} (${ct.split(';')[0]}) ${body.replace(/\s+/g, ' ').slice(0, 140)}`);
    else if (Date.now() - t0 > 4000) console.log(`⚠ slow ${Date.now() - t0}ms ${u}`);
  }
  console.log(`\n${ok} GET routes answered 200 JSON/file, ${bad.length} did not`);
})();
