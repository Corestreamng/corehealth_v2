/** Shared helpers for the HR walk: a request that never throws, and result logging. */
const { delay } = require('../lib');

/** Same as the forms do: AJAX request with CSRF; returns {status, json, text, redirected, url}. */
async function req(page, method, url, body, { multipart = false } = {}) {
  return page.evaluate(async (method, url, body) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const headers = { Accept: 'application/json, text/javascript, */*; q=0.01', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token };
    let payload;
    if (body && method !== 'GET') { headers['Content-Type'] = 'application/x-www-form-urlencoded; charset=UTF-8'; const sp = new URLSearchParams(); const add = (k, v) => Array.isArray(v) ? (v.length ? v.forEach((x) => add(k + '[]', x)) : null) : sp.append(k, v); Object.entries(body).forEach(([k, v]) => add(k, v)); payload = sp.toString(); }
    if (body && method === 'GET') url += (url.includes('?') ? '&' : '?') + new URLSearchParams(body).toString();
    const r = await fetch(url, { method, headers, body: payload, credentials: 'same-origin' });
    const text = await r.text();
    let json = null; try { json = JSON.parse(text); } catch (e) { /* html */ }
    return { status: r.status, redirected: r.redirected, url: r.url.replace(location.origin, ''), json, text: json ? null : text.slice(0, 300).replace(/\s+/g, ' ') };
  }, method, url, body || null);
}

const results = [];
function check(name, ok, detail = '') {
  results.push({ name, ok, detail });
  console.log(`${ok ? '✔' : '✘'} ${name}${detail ? ' — ' + detail : ''}`);
  return ok;
}
const errs = (r) => (r.json && r.json.errors ? Object.keys(r.json.errors).join(',') : '');
module.exports = { req, check, results, errs, delay };
