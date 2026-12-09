/** Native staff app (Flutter web build): every HR destination opens, lists load, the New form opens with its dropdowns, and an empty save shows the errors. */
const n = require('./native_lib');
const fs = require('fs');
const OUT = process.env.SHOTS || '/tmp/claude-1000/s/657099352241/scratchpad/shots/native/';
fs.mkdirSync(OUT, { recursive: true });
const ALL = ['Leave Calendar', 'Leave Types', 'Leave Requests', 'Leave Balances', 'Disciplinary', 'Suspensions', 'Terminations', 'Pay Heads', 'Salary Profiles', 'Payroll', 'Staff Registry', 'Promotions', 'Qualifications', 'Trainings', 'Medical Exams', 'Follow-ups', 'Units', 'Cadres', 'Grade Levels'];
const ITEMS = process.env.ITEMS ? process.env.ITEMS.split(',') : ALL;
const uniq = (a) => [...new Set(a)].filter((s) => s && !/\n/.test(s) && s.length < 90);

(async () => {
  const { browser, page, log } = await n.open({ width: Number(process.env.W || 1280), height: Number(process.env.H || 900) });
  await n.signIn(page);
  const openHr = async () => { await page.mouse.move(136, 600); await page.mouse.wheel({ deltaY: 2000 }); await n.delay(700); const l = await n.labels(page); if (!l.includes('Leave Types')) { await n.tap(page, /^Human Resources$/); await n.delay(1200); await page.mouse.move(136, 600); await page.mouse.wheel({ deltaY: 2000 }); await n.delay(700); } };
  await openHr();
  const base = new Set(uniq(await n.labels(page)));
  ALL.concat(['Human Resources']).forEach((x) => base.add(x));
  for (const item of ITEMS) {
    const mark = log.length;
    try {
      await openHr();
      await n.tap(page, new RegExp('^' + item.replace(/[-/]/g, '.') + '$'));
      await n.delay(3500);
      const lab = uniq(await n.labels(page)).filter((s) => !base.has(s));
      const empty = lab.some((s) => /no (records|data|results|items)|nothing/i.test(s));
      const slug = item.toLowerCase().replace(/[^a-z]+/g, '-');
      await page.screenshot({ path: OUT + slug + '.png' });
      const newBtn = lab.find((s) => /^(New|Add|Record|Issue|Create|Request)\b/i.test(s));
      let form = '';
      if (newBtn) {
        await n.tap(page, new RegExp('^' + newBtn.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '$'));
        await n.delay(2200);
        const f = uniq(await n.labels(page)).filter((s) => !base.has(s) && !lab.includes(s));
        await page.screenshot({ path: OUT + slug + '-new.png' });
        const save = f.find((s) => /^(Save|Create|Submit|Add|Record|Issue|Send|Apply)\b/i.test(s));
        let after = [];
        if (save) { await n.tap(page, new RegExp('^' + save.replace(/[.*+?^${}()|[\]\\]/g, '\\$&') + '$')); await n.delay(1500); after = uniq(await n.labels(page)).filter((s) => /required|enter|select|choose|invalid|must/i.test(s)); await page.screenshot({ path: OUT + slug + '-empty.png' }); }
        form = ` | form: ${f.slice(0, 14).join(', ')} | empty save → ${save ? (after.slice(0, 4).join('; ') || 'NO ERROR SHOWN') : 'no save button'}`;
        await page.keyboard.press('Escape'); await n.delay(600);
      }
      const errs = log.slice(mark);
      console.log(`${errs.length ? '✘' : '✔'} ${item} — ${lab.slice(0, 10).join(', ').slice(0, 170)}${empty ? ' [EMPTY]' : ''}${form}${errs.length ? '\n    API: ' + errs.join(' ; ') : ''}`);
    } catch (e) { console.log(`✘ ${item} — script: ${e.message.split('\n')[0]}`); }
  }
  await browser.close();
})();
