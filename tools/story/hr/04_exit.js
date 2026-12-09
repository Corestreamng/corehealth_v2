/** Suspension lift, termination exit completion (final settlement expense) and the direct suspension/termination forms. */
const { start, go, state } = require('../lib');
const { req, check, errs } = require('./lib_hr');
const plus = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };
const J = (r) => JSON.stringify(r.json || r.text).slice(0, 240);

(async () => {
  const d = state().hrDiscipline;
  const { browser, page } = await start();
  await go(page, '/hr/suspensions', 2500);
  let r = await req(page, 'POST', '/hr/suspensions', {});
  check('Empty suspension form rejected', r.status === 422 && /reason/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', '/hr/suspensions', { staff_id: 6, start_date: plus(5), end_date: plus(1), reason: 'bad dates' });
  check('Suspension end before start rejected', r.status === 422 && /end_date/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', `/hr/suspensions/${d.suspension}/lift`, { notes: 'Retraining done' });
  check('Suspension lifted', r.status === 200 && r.json?.success, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/suspensions/${d.suspension}/lift`, { notes: 'again' });
  check('Lifting twice is refused with a message', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);

  await go(page, '/hr/terminations', 2500);
  r = await req(page, 'POST', '/hr/terminations', {});
  check('Empty termination form rejected', r.status === 422 && /termination_type/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', `/hr/terminations/${d.termination}/complete`, { final_settlement_amount: -5 });
  check('Negative settlement rejected', r.status === 422 && /final_settlement_amount/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', `/hr/terminations/${d.termination}/complete`, { clearance_completed: 1, exit_interview_conducted: 1, exit_interview_notes: 'Story exit interview', final_payment_processed: 1, final_settlement_amount: 150000 });
  check('Exit completed with final settlement', r.status === 200 && r.json?.success, `${r.status} ${J(r)}`);
  r = await req(page, 'GET', `/hr/terminations/${d.termination}`);
  console.log('  termination after:', J(r));
  await browser.close();
})();
