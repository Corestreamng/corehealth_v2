/** Native check of the gap fixes: Initialise balances, Import + template, calendar clashes/busiest days/departments, query link on Suspend staff. */
const n = require('./native_lib');
const OUT = require('path').resolve(__dirname, '../../../docs/public/images/workbenches/playbook/');
(async () => {
  const { browser, page, log } = await n.open({ width: 1280, height: 900 });
  await n.signIn(page);
  const goto = (item) => n.hrItem(page, item);
  const has = async (re) => (await n.allLabels(page)).some((x) => re.test(x));
  const shot = async (name) => page.screenshot({ path: `${OUT}/${name}.jpg`, type: 'jpeg', quality: 82 });
  const res = [];
  const ok = (name, c) => { res.push(c); console.log(`${c ? '✔' : '✘'} ${name}`); };
  await goto('Leave Balances'); ok('Leave balances: Initialise balances button', await has(/^Initialise balances$/));
  await n.tap(page, /^Initialise balances$/); await n.delay(1500); ok('Initialise sheet asks for the year', await has(/^Initialise leave balances$/) && await has(/^Year/)); await page.keyboard.press('Escape'); await n.delay(600);
  await goto('Qualifications'); ok('Qualifications: Import button', await has(/^Import$/)); await n.tap(page, /^Import$/); await n.delay(1500); ok('Import sheet has the file field', await has(/Spreadsheet/)); await page.keyboard.press('Escape'); await n.delay(600);
  await goto('Trainings'); ok('Trainings: Import button', await has(/^Import$/));
  await goto('Staff Registry'); ok('Staff registry: Download button', await has(/^Download$/)); await n.tap(page, /^Download$/); await n.delay(1000); ok('Staff registry: CSV export option', await has(/Staff register \(CSV\)/)); await page.keyboard.press('Escape'); await n.delay(600);
  await goto('Leave Calendar'); await n.delay(1500); ok('Calendar: clashes section', await has(/clashes/i)); ok('Calendar: by department', await has(/By department/));
  await shot('hr-native-calendar');
  await goto('Suspensions'); await n.tap(page, /^Suspend staff$/); await n.delay(2000); ok('Suspend staff: related query field', await has(/Related disciplinary query|No related query/)); await shot('hr-native-suspend'); await page.keyboard.press('Escape');
  console.log(log, res.filter(Boolean).length + '/' + res.length);
  await browser.close();
})();
