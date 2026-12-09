/** Native staff app screenshots (Flutter web build) for the HR playbook: the forms that gained fields. */
const n = require('./native_lib');
const OUT = require('path').resolve(__dirname, '../../../docs/public/images/workbenches/playbook/');
(async () => {
  const { browser, page, log } = await n.open({ width: 1280, height: 900 });
  await n.signIn(page);
  const goto = async (item) => { await page.mouse.move(136, 600); await page.mouse.wheel({ deltaY: 1500 }); await n.delay(700); const l = await n.labels(page); if (!l.includes('Leave Types')) { await n.tap(page, /^Human Resources$/); await n.delay(1200); } await n.tap(page, new RegExp('^' + item + '$')); await n.delay(3500); };
  const shot = async (name) => { await page.screenshot({ path: `${OUT}/${name}.jpg`, type: 'jpeg', quality: 82 }); console.log('  📸', name); };
  await goto('Leave Requests'); await n.tap(page, /^New leave request$/); await n.delay(2000); await shot('hr-native-leave-new'); await page.keyboard.press('Escape'); await n.delay(700);
  await goto('Leave Types'); await n.tap(page, /^New leave type$/); await n.delay(2000); await shot('hr-native-leave-type-new'); await page.keyboard.press('Escape'); await n.delay(700);
  await goto('Disciplinary'); await shot('hr-native-disciplinary');
  console.log(log);
  await browser.close();
})();
