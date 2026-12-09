/** Drives the Flutter web build of the staff app through its accessibility tree (labels), so the canvas UI can be clicked and read. */
const puppeteer = require('puppeteer-core');
const NATIVE = process.env.NATIVE_URL || 'http://localhost:8099/';
const delay = (ms) => new Promise((r) => setTimeout(r, ms));
async function open({ width = 1280, height = 900 } = {}) {
  const browser = await puppeteer.launch({ executablePath: process.env.CHROME_PATH || '/opt/google/chrome/google-chrome', headless: 'new', args: ['--no-sandbox', '--disable-web-security'] });
  const page = await browser.newPage();
  await page.setViewport({ width, height });
  const log = [];
  page.on('console', (m) => { if (m.type() === 'error') log.push(m.text().slice(0, 200)); });
  page.on('response', (r) => { if (r.status() >= 400 && /\/api\//.test(r.url())) log.push(`${r.status()} ${r.request().method()} ${r.url().replace(/^https?:\/\/[^/]+/, '')}`); });
  await page.goto(NATIVE, { waitUntil: 'networkidle2', timeout: 90000 });
  for (let i = 0; i < 8; i++) { // the engine can need a few seconds before the accessibility switch exists
    await delay(2500);
    await page.evaluate(() => { const e = document.querySelector('flt-semantics-placeholder, [aria-label="Enable accessibility"]'); if (e) e.click(); });
    await delay(800);
    if (await page.evaluate(() => document.querySelectorAll('flt-semantics').length > 0)) break;
  }
  return { browser, page, log };
}
/** Visible labels of the semantics tree. */
const labels = (page) => page.evaluate(() => [...document.querySelectorAll('flt-semantics')].map((e) => (e.getAttribute('aria-label') || e.textContent || '').trim()).filter(Boolean));
/** Click the first semantics node whose label matches. */
async function tap(page, re, { nth = 0 } = {}) {
  const box = await page.evaluate((src, nth) => {
    const r = new RegExp(src, 'i');
    const hits = [...document.querySelectorAll('flt-semantics')].filter((e) => r.test((e.getAttribute('aria-label') || e.textContent || '').trim()));
    const e = hits[nth]; if (!e) return null;
    const b = e.getBoundingClientRect(); return { x: b.x + b.width / 2, y: b.y + b.height / 2 };
  }, re.source, nth);
  if (!box) throw new Error('nothing to tap: ' + re);
  if (box.x < 272 && (box.y < 110 || box.y > 800)) { // an item of the side menu scrolled out of view: bring it in
    await page.mouse.move(136, 450); await page.mouse.wheel({ deltaY: box.y < 110 ? -(110 - box.y + 200) : box.y - 700 }); await delay(700);
    return tap(page, re, { nth });
  }
  await page.mouse.click(box.x, box.y); await delay(900);
}
const type = async (page, text) => { await page.keyboard.type(text, { delay: 15 }); await delay(300); };
module.exports = { open, labels, tap, type, delay, NATIVE };

/** Skip onboarding, connect to the local server and sign in (default sysadmin). */
async function signIn(page, email = 'sysadmin@mail.com', password = '123456') {
  await tap(page, /^Skip$/); await delay(1200);
  await page.mouse.click(640, 445); await type(page, '127.0.0.1:8000'); await tap(page, /^Connect$/); await delay(3500);
  await page.mouse.click(960, 391); await type(page, email);
  await page.mouse.click(930, 458); await type(page, password);
  await page.mouse.click(960, 531);
  await delay(6000);
}
module.exports.signIn = signIn;
