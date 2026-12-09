/**
 * Store, Accounts & Payroll playbook runner: shared helpers.
 *
 * Drives the local app (anonymised data only) as sysadmin, keeps the story's ids in
 * tools/story/state.json and saves screenshots under docs/public/images/workbenches/playbook/.
 * Usage: node tools/story/<step>.js   (APP_URL, CHROME_PATH optional)
 */
const puppeteer = require('puppeteer-core');
const fs = require('fs');
const path = require('path');

const BASE = process.env.APP_URL || 'http://127.0.0.1:8000';
const CHROME = process.env.CHROME_PATH || '/opt/google/chrome/google-chrome';
const OUT = path.resolve(__dirname, '../../docs/public/images/workbenches/playbook');
const STATE = path.resolve(__dirname, 'state.json');

const delay = (ms) => new Promise((r) => setTimeout(r, ms));

function state() {
  return fs.existsSync(STATE) ? JSON.parse(fs.readFileSync(STATE, 'utf8')) : {};
}

function save(patch) {
  const s = { ...state(), ...patch };
  fs.writeFileSync(STATE, JSON.stringify(s, null, 2));
  return s;
}

async function start({ width = 1440, height = 900, email = process.env.STORY_EMAIL || 'sysadmin@mail.com', password = process.env.STORY_PASSWORD || '123456' } = {}) {
  fs.mkdirSync(OUT, { recursive: true });
  const browser = await puppeteer.launch({ executablePath: CHROME, headless: 'new', args: ['--no-sandbox', '--disable-dev-shm-usage', `--window-size=${width},${height}`] });
  const page = await browser.newPage();
  await page.setViewport({ width, height });
  page.on('dialog', (d) => d.accept());
  await page.goto(`${BASE}/login`, { waitUntil: 'domcontentloaded' });
  await page.type('#email', email);
  await page.type('#password', password);
  await Promise.all([page.waitForNavigation({ waitUntil: 'domcontentloaded' }), page.keyboard.press('Enter')]);
  return { browser, page };
}

/** A JSON request from inside the signed-in page (session cookie + CSRF token). */
async function api(page, method, url, body) {
  const res = await page.evaluate(async (method, url, body) => {
    const token = document.querySelector('meta[name="csrf-token"]')?.content;
    const r = await fetch(url, {
      method,
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
      body: body ? JSON.stringify(body) : undefined,
    });
    const text = await r.text();
    let json = null;
    try { json = JSON.parse(text); } catch (e) { /* html */ }
    return { status: r.status, json, text: json ? null : text.slice(0, 400) };
  }, method, url, body || null);
  if (res.status >= 400) {
    throw new Error(`${method} ${url} → ${res.status}: ${JSON.stringify(res.json || res.text).slice(0, 600)}`);
  }
  return res.json;
}

async function go(page, url, wait = 2500) {
  await page.goto(url.startsWith('http') ? url : `${BASE}${url}`, { waitUntil: 'networkidle2', timeout: 90000 }).catch(() => {});
  await delay(wait);
}

/** Wait until no DataTables "processing" overlay or spinner is visible. */
async function settle(page, timeout = 20000) {
  await page.waitForFunction(() => {
    const visible = (el) => el && el.offsetParent !== null && getComputedStyle(el).display !== 'none' && getComputedStyle(el).visibility !== 'hidden';
    return ![...document.querySelectorAll('.dataTables_processing')].some(visible);
  }, { timeout }).catch(() => {});
  await delay(500);
}

async function shot(page, name, opts = {}) {
  await settle(page);
  const file = path.join(OUT, `${name}.jpg`);
  await page.screenshot({ path: file, type: 'jpeg', quality: 82, ...opts });
  console.log('  📸', path.relative(process.cwd(), file));
  return file;
}

/**
 * Make sure the signed-in nurse has a fresh shift on the ward, so the workbench is not
 * covered by the "End Overdue Shift" or "Start Shift" overlays.
 */
async function freshShift(page, wardId) {
  await go(page, '/nursing-workbench', 2500);
  const ended = await api(page, 'POST', '/nursing-workbench/shift/end', {
    concluding_notes: 'Shift closed before the store and accounts playbook run', create_handover: 0,
  }).catch(() => null);
  if (ended) console.log('  shift ended:', ended.message || 'ok');
  const pending = await api(page, 'GET', '/nursing-workbench/shift/pending-handovers').catch(() => ({}));
  const ids = (pending.handovers || pending.data || []).map((h) => h.id);
  const started = await api(page, 'POST', '/nursing-workbench/shift/start', { ward_id: wardId, shift_type: 'morning', acknowledged_handovers: ids });
  console.log('  shift started:', started.message || 'ok');
}

/** Start a billing shift (Billing workbench blocks the page with "Start Your Shift" without one). */
async function billingShift(page) {
  await go(page, '/billing-workbench', 2000);
  await api(page, 'POST', '/billing-workbench/end-shift', { concluding_notes: 'Shift closed before the playbook run' }).catch(() => null);
  await api(page, 'POST', '/nursing-workbench/shift/end', { concluding_notes: 'Shift closed before the playbook run', create_handover: 0 }).catch(() => null);
  const r = await api(page, 'POST', '/billing-workbench/start-shift', { shift_type: 'morning' });
  console.log('  billing shift:', r.message || 'ok');
}

module.exports = { BASE, OUT, delay, state, save, start, api, go, shot, settle, freshShift, billingShift };
