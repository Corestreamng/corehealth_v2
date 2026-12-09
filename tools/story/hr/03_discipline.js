/** Discipline lifecycle: query → response → decision (warning | suspension | termination) → lift / complete exit. */
const { start, go, save } = require('../lib');
const { req, check, errs } = require('./lib_hr');
const plus = (n) => { const d = new Date(); d.setDate(d.getDate() + n); return d.toISOString().slice(0, 10); };
const J = (r) => JSON.stringify(r.json || r.text).slice(0, 220);

(async () => {
  const { browser, page } = await start();
  await go(page, '/hr/disciplinary', 2500);
  const staff = (await req(page, 'GET', '/hr/staff-registry/data', { draw: 1, start: 0, length: 40, 'search[value]': '' })).json.data.filter((s) => s.employment_status === 'active');
  const demo = { id: 1118 };
  const [w, s, t] = [demo, demo, demo];
  const doc = await start({ email: 'doctor@demo.corestream.ng', password: 'CoreHealthDemo2026' });
  await go(doc.page, '/hr/ess/my-disciplinary', 2000);
  save({ hrDiscipline: { warn: w.id, susp: s.id, term: t.id } });

  let r = await req(page, 'POST', '/hr/disciplinary', {});
  check('Empty query form rejected', r.status === 422 && /subject/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', '/hr/disciplinary', { staff_id: w.id, subject: 'x', description: 'y', severity: 'bogus' });
  check('Invalid severity rejected', r.status === 422 && /severity/.test(errs(r)), `${r.status} ${errs(r)}`);

  const make = async (staffRow, subject) => {
    const x = await req(page, 'POST', '/hr/disciplinary', { staff_id: staffRow.id, subject, description: 'Story run: ' + subject, severity: 'minor' });
    check(`Query issued: ${subject}`, x.status === 200 && x.json?.success !== false, `${x.status} ${J(x)}`);
    return x.json?.data?.id || x.json?.query?.id || x.json?.id;
  };
  const q1 = await make(w, 'Late to ward round');
  const q2 = await make(s, 'Medication error');
  const q3 = await make(t, 'Falsified record');
  console.log('  ids', q1, q2, q3);

  // decision before response
  r = await req(page, 'POST', `/hr/disciplinary/${q1}/decide`, { hr_decision: 'too early', outcome: 'warning' });
  check('Decision before the staff has responded is refused', r.status >= 400, `${r.status} ${J(r)}`);
  // response as sysadmin (may be refused: not the queried staff)
  r = await req(page, 'POST', `/hr/disciplinary/${q1}/respond`, {});
  check('Empty response rejected', r.status === 422, `${r.status} ${errs(r)}`);
  for (const q of [q1, q2, q3]) {
    r = await req(doc.page, 'POST', `/hr/ess/my-disciplinary/${q}/respond`, { response: 'I was delayed by an emergency admission.' });
    console.log(`  respond ${q} →`, r.status, J(r));
  }
  const show = await req(page, 'GET', `/hr/disciplinary/${q1}`);
  console.log('  q1 status after respond:', show.json?.query?.status || show.json?.data?.status || J(show));

  // decisions
  const outcomes = (await req(page, 'GET', '/hr/disciplinary/create')).status;
  r = await req(page, 'POST', `/hr/disciplinary/${q2}/decide`, { hr_decision: 'Suspend', outcome: 'suspension' });
  check('Suspension decision without suspension fields rejected', r.status === 422 && /suspension_type/.test(errs(r)), `${r.status} ${errs(r)}`);
  r = await req(page, 'POST', `/hr/disciplinary/${q3}/decide`, { hr_decision: 'Terminate', outcome: 'termination', termination_notice_date: plus(0), termination_last_working_day: plus(-5), termination_type: 'involuntary', termination_reason_category: 'misconduct' });
  check('Termination with last day before notice rejected', r.status === 422 && /last_working_day/.test(errs(r)), `${r.status} ${errs(r)}`);

  r = await req(page, 'POST', `/hr/disciplinary/${q1}/decide`, { hr_decision: 'Verbal warning recorded.', outcome: 'warning' });
  check('Warning decision recorded', r.status === 200 && r.json?.success !== false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/disciplinary/${q2}/decide`, { hr_decision: 'Suspended pending retraining.', outcome: 'suspension', suspension_type: 'paid', suspension_days: 5, suspension_start_date: plus(0), suspension_message: 'Retraining' });
  check('Suspension decision creates a suspension', r.status === 200 && r.json?.success !== false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/disciplinary/${q3}/decide`, { hr_decision: 'Terminated for gross misconduct.', outcome: 'termination', termination_type: 'involuntary', termination_reason_category: 'misconduct', termination_notice_date: plus(0), termination_last_working_day: plus(14) });
  check('Termination decision creates a termination', r.status === 200 && r.json?.success !== false, `${r.status} ${J(r)}`);
  r = await req(page, 'POST', `/hr/disciplinary/${q1}/decide`, { hr_decision: 'again', outcome: 'warning' });
  check('Deciding a closed query again is refused', r.status >= 400, `${r.status} ${J(r)}`);
  r = await req(page, 'DELETE', `/hr/disciplinary/${q1}`);
  check('A decided query cannot be deleted', r.status >= 400 || r.json?.success === false, `${r.status} ${J(r)}`);

  // suspension / termination lists
  const sus = (await req(page, 'GET', '/hr/suspensions', { draw: 1, start: 0, length: 20 })).json;
  const mine = sus.data.find((x) => x.staff_id === s.id || /Medication/.test(JSON.stringify(x)));
  console.log('  suspensions:', sus.recordsTotal, mine ? 'found ' + mine.id : 'NOT FOUND');
  const ter = (await req(page, 'GET', '/hr/terminations', { draw: 1, start: 0, length: 20 })).json;
  const tm = ter.data.find((x) => x.staff_id === t.id);
  console.log('  terminations:', ter.recordsTotal, tm ? 'found ' + tm.id : 'NOT FOUND');
  save({ hrDiscipline: { warn: w.id, susp: s.id, term: t.id, suspension: mine?.id, termination: tm?.id } });
  await doc.browser.close();
  await browser.close();
})();
