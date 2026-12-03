#!/usr/bin/env python3
"""
Demo records for the HR and Staff Self Service screens (local development only; used for the docs screenshots).

Everything is created through the app's own API (the web controllers), so validation, numbering and observers run
as in real use. Dates are relative to today. Safe to run again: it stops if the demo records already exist.

    python3 tools/seed_hr_demo.py            # http://127.0.0.1:8000, sysadmin@mail.com / 123456
"""
import datetime as dt
import sys

import requests

BASE = 'http://127.0.0.1:8000'
MARK = 'Ward rota review'  # the first follow-up this script creates: its presence means "already seeded"

today = dt.date.today()
day = lambda n: (today + dt.timedelta(days=n)).isoformat()

r = requests.post(f'{BASE}/api/mobile/staff/login', json={'email': 'sysadmin@mail.com', 'password': '123456', 'device_name': 'hr-demo'},
                  headers={'Accept': 'application/json'}, timeout=60)
r.raise_for_status()
H = {'Authorization': 'Bearer ' + r.json()['data']['token'], 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest'}


def get(path, **params):
    return requests.get(f'{BASE}/api/mobile/hr/{path}', params=params, headers=H, timeout=60).json()


def send(method, path, body=None, label=None):
    x = requests.request(method, f'{BASE}/api/mobile/hr/{path}', json=body or {}, headers=H, timeout=120)
    ok = x.status_code < 300
    print(('ok  ' if ok else 'FAIL'), x.status_code, label or path, '' if ok else x.text[:220])
    try:
        return x.json() if ok else None
    except ValueError:
        return None


def rows(path, n=50):
    return get(path, **{'draw': 1, 'start': 0, 'length': n, 'search[regex]': 'false'}).get('data', [])


if any(MARK in str(x.get('subject', '')) for x in rows('follow-ups')):
    sys.exit('Demo records already present.')

me = get('ess')['staff']
me_id = int(me['id'])
registry = rows('staff-registry/data', 600)
mine = [s for s in registry if str(s.get('department_id')) == str(me.get('department_id')) and int(s['id']) != me_id]
others = [s for s in registry if int(s['id']) != me_id and s not in mine]
team = (mine + others)[:8]
ids = [int(s['id']) for s in team]
spare = [int(s['id']) for s in others[20:23]]  # people who get suspended or terminated: not in the team above
types = {t['name']: int(t['id']) for t in rows('leave-types')}
notice = {int(t['id']): int(float(t.get('min_days_notice') or 0)) for t in rows('leave-types')}
annual, casual, sick = types.get('Annual Leave'), types.get('Casual Leave'), types.get('Sick Leave')


def leave(staff, kind, start, end, reason, steps=()):
    shift = max(0, notice.get(kind, 0) + 1 - start)  # the web refuses a leave requested inside its notice period
    start, end = start + shift, end + shift
    out = send('POST', 'leave-requests', {'staff_id': staff, 'leave_type_id': kind, 'start_date': day(start), 'end_date': day(end), 'reason': reason,
                                          'contact_during_leave': '08030000000'}, f'leave for staff {staff}')
    if out is None:
        return
    newest = max(rows('leave-requests', 200), key=lambda x: int(x['id']))
    for step, body in steps:
        send('POST', f"leave-requests/{newest['id']}/{step}", body, f'leave {step}')


# Initialise this year's and next year's balances so requests that cross into January have something to draw on
for year in {today.year, (today + dt.timedelta(days=60)).year}:
    send('POST', 'leave-balances/initialize', {'year': year, 'staff_ids': ids + [me_id]}, f'balances {year}')

leave(ids[0], casual, 0, 2, 'Family event out of town', [('supervisor-approve', {}), ('hr-approve', {})])
leave(ids[1], annual, 0, 9, 'End of year annual leave', [('supervisor-approve', {}), ('hr-approve', {})])
leave(ids[2], annual, 14, 20, 'Travel for the holidays')
leave(ids[3], casual, 6, 7, 'Personal appointment')
leave(ids[4], sick, 1, 3, 'Doctor advised rest', [('supervisor-approve', {})])
leave(ids[5], annual, 18, 22, 'Wedding in the family', [('reject', {'reason': 'The ward is short staffed that week'})])

# My own request, through self service
send('POST', 'ess/my-leave/request', {'leave_type_id': annual, 'start_date': day(21), 'end_date': day(25), 'reason': 'Year end break'}, 'my leave request')


def query(staff, subject, severity, text):
    send('POST', 'disciplinary', {'staff_id': staff, 'subject': subject, 'description': text, 'severity': severity, 'incident_date': day(-6),
                                  'response_deadline': day(7), 'expected_response': 'A written explanation'}, f'query {subject}')
    return max(rows('disciplinary', 200), key=lambda x: int(x['id']))


query(me_id, 'Late handover on night shift', 'minor', 'The night shift handover was completed forty minutes late.')
q = query(ids[2], 'Unrecorded stock use', 'moderate', 'Consumables were used on the ward without being recorded.')
send('POST', f"disciplinary/{q['id']}/respond", {'response': 'The items were used in an emergency and recorded the next morning.'}, 'query reply')
q = query(ids[3], 'Absence without notice', 'major', 'Absent for a full shift without informing the unit head.')

for staff, name in ((ids[0], 'Registered Midwife'), (ids[1], 'BSc Nursing Science'), (ids[3], 'Diploma in Health Records'), (me_id, 'MSc Health Informatics')):
    send('POST', 'qualifications', {'staff_id': staff, 'type': 'additional', 'qualification_name': name, 'institution': 'University of Jos',
                                    'year_of_graduation': today.year - 3, 'date_obtained': day(-900)}, f'qualification {name}')

for staff, title, status, start, end in ((ids[0], 'Basic Life Support refresher', 'planned', 5, 6), (ids[1], 'Infection prevention and control', 'in_progress', -2, 3),
                                         (ids[4], 'Records confidentiality', 'completed', -40, -39), (me_id, 'Leadership for unit heads', 'planned', 12, 14)):
    send('POST', 'trainings', {'staff_id': staff, 'type': 'attended', 'title': title, 'institution': 'Hospital training unit', 'status': status,
                               'start_date': day(start), 'end_date': day(end)}, f'training {title}')

for staff, result, due in ((ids[0], 'fit', 8), (ids[2], 'conditional', 16), (ids[5], 'fit', 25), (me_id, 'fit', 300)):
    send('POST', 'medical-exams', {'staff_id': staff, 'exam_date': day(-340), 'exam_type': 'periodic', 'result': result, 'next_exam_due': day(due),
                                   'conducted_by': 'Staff clinic'}, f'medical exam {staff}')

grades = get('grade-levels')['gradeLevels']
for i, (staff, title) in enumerate(((ids[0], 'Senior Nursing Officer'), (ids[1], 'Principal Records Officer'), (ids[4], 'Senior Pharmacist'))):
    send('POST', 'promotions', {'staff_id': staff, 'to_grade_level_id': grades[i + 3]['id'], 'to_job_title': title, 'promotion_date': day(-20 - i),
                                'effective_date': day(-15), 'authority': 'Management board', 'remarks': 'Annual promotion exercise'}, f'promotion {title}')

for staff, subject, priority, due in ((ids[0], MARK, 'medium', 4), (ids[1], 'Confirm professional licence renewal', 'high', 2), (ids[3], 'Collect outstanding certificate', 'low', 15)):
    send('POST', 'follow-ups', {'staff_id': staff, 'subject': subject, 'details': 'Follow up with the staff member.', 'priority': priority, 'due_date': day(due)}, f'follow-up {subject}')

# Salary profiles, then two payroll batches: last month paid, this month approved (so payslips show in self service)
heads = get('pay-heads')['all']
have = {int(x['staff_id']) for x in rows('salary-profiles', 200)}
for n, staff in enumerate([me_id] + ids[:5]):
    if staff in have:
        continue
    items = [{'pay_head_id': h['id'], 'calculation_type': 'percentage' if h['type'] == 'deduction' else 'fixed', 'calculation_base': 'basic_salary',
              'value': 5 if h['type'] == 'deduction' else 25000} for h in heads]
    send('POST', 'salary-profiles', {'staff_id': staff, 'basic_salary': 180000 + n * 15000, 'effective_date': day(-120), 'pay_frequency': 'monthly', 'items': items}, f'salary profile {staff}')

first = today.replace(day=1)
last_month = (first - dt.timedelta(days=1)).replace(day=1)
for month, pay in ((last_month, True), (first, False)):
    end = (month.replace(day=28) + dt.timedelta(days=4)).replace(day=1) - dt.timedelta(days=1)
    out = send('POST', 'payroll', {'pay_period': month.strftime('%Y-%m'), 'work_period_start': month.isoformat(), 'work_period_end': end.isoformat(),
                                   'description': f"Payroll - {month.strftime('%B %Y')}", 'selection_mode': 'custom', 'staff_ids': [me_id] + ids[:5],
                                   'duplicate_action': 'skip'}, f'payroll {month:%B}')
    if out is None:
        continue
    batch = max(rows('payroll', 200), key=lambda x: int(x['id']))
    send('POST', f"payroll/{batch['id']}/submit", {}, 'payroll submit')
    send('POST', f"payroll/{batch['id']}/approve", {'comments': 'Checked'}, 'payroll approve')
    if pay:
        send('POST', f"payroll/{batch['id']}/mark-paid", {'payment_method': 'cash', 'comments': 'Paid in cash'}, 'payroll mark paid')

# Suspensions and a termination, for people outside the team (a suspension switches the account off)
if len(spare) == 3:
    send('POST', 'suspensions', {'staff_id': spare[0], 'start_date': day(-12), 'end_date': day(-5), 'reason': 'Pending inquiry', 'suspension_message': 'Please contact HR'}, 'suspension to lift')
    s = max(rows('suspensions', 100), key=lambda x: int(x['id']))
    send('POST', f"suspensions/{s['id']}/lift", {'notes': 'Inquiry closed'}, 'lift suspension')
    send('POST', 'suspensions', {'staff_id': spare[1], 'start_date': day(-1), 'end_date': day(13), 'reason': 'Gross breach of ward protocol', 'suspension_message': 'Please contact HR'}, 'active suspension')
    send('POST', 'terminations', {'staff_id': spare[2], 'termination_type': 'voluntary', 'reason': 'Relocating to another state', 'notice_date': day(-3), 'last_working_day': day(27)}, 'resignation')

# "On leave today" cannot be created through the web rules (every leave type needs notice): move one approved
# request to start today with `php artisan tinker` if that figure should not be zero.
print('done')
