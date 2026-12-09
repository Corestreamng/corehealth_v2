# Staff App: Human Resources and My Workspace

The staff app carries the **Human Resources** section and your own **Staff Workspace** pages. They use the same records, rules and permissions as the web, so what you see and may do follows your account.

**Who this is for**

- **Every staff member:** leave, payslips, queries and personal details.
- **Unit and department heads:** the team's leave approvals and calendar.
- **HR officers and managers:** leave, discipline, payroll, the staff register and hospital structure.

```mermaid
flowchart LR
    A[Staff requests leave] --> B{Supervisor}
    B -->|approves| C[HR approves]
    B -->|rejects| D[Staff sees the reason]
    C --> E[Leave calendar]
    F[HR issues a query] --> G[Staff replies] --> H[HR records a decision]
    I[Salary profiles] --> J[Payroll batch] --> K[Approve] --> L[Staff downloads payslip]
```

## 1. My Workspace

**Where:** open the workspace name at the top of the screen, choose **Staff Workspace**, then My Profile, ESS Dashboard, My Leave, My Payslips or My Disciplinary. The row of tabs at the top moves between them.

### Overview

Your employment facts, with counts of leave waiting, queries to answer and approvals waiting for you.

![My Workspace overview](/images/workbenches/native-phone-ess-overview.png)

### My Leave

Your balances and your requests. Tap **Request leave**. Leave type, start date, end date and reason are needed; half day, handover notes and a contact number are optional. The hospital's notice period and balance rules apply, and the app shows the server's message if a request is refused. A request can be cancelled with the ⊗ button while it is still open.

![My leave balances and requests](/images/workbenches/native-phone-ess-leave.png)

**Next:** your supervisor decides, then HR.

### Payslips

Payslips from approved and paid payroll batches. The download button saves the hospital's own payslip file.

![My payslips](/images/workbenches/native-phone-ess-payslips.png)

### Queries and warnings

Queries issued to you. **Reply** appears on a query that is waiting for your answer. After you reply, HR records the decision.

![My queries](/images/workbenches/native-phone-ess-queries.png)

### Profile

Tap **Edit details** to change your phone number, address and emergency contact, or **Change password**.

![My profile](/images/workbenches/native-phone-ess-profile.png)

## 2. Team approvals and team calendar (supervisors)

**Where:** Staff Workspace, then scroll the tabs to **Team approvals** or **Team calendar**. Only unit and department heads with the approval permission can use them; others see "Not available".

Approve or reject a request that is still pending. Rejecting needs a reason; approval remarks are optional. Your own request shows no buttons, because someone else decides it.

![Team approvals](/images/workbenches/native-phone-ess-approvals.png)

![Team calendar](/images/workbenches/native-phone-ess-team.png)

**Next:** a request you approve moves to HR for final approval.

## 3. HR Workbench

**Where:** choose **Human Resources**, then **HR Workbench**. It shows today's figures: active staff, staff on leave, leave to decide, open queries, suspensions, payroll waiting, licences expiring and medical exams due.

![HR workbench](/images/workbenches/native-phone-hr-workbench.png)

## 4. Leave

Leave Requests, Leave Balances, Leave Types and the Leave calendar share one row of tabs.

- **New leave request:** staff member, leave type, dates and reason.
- **Open a request** to see it and take the next step: Approve (supervisor), Approve (HR), Reject (reason needed), Cancel, or Recall (reason needed) once approved.
- **Leave Balances:** open a balance and use **Adjust balance** to add or remove days, with a reason.
- **Leave Types:** name, code and days a year are needed.

![Leave requests](/images/workbenches/native-phone-hr-leave-requests.png)

![A leave request](/images/workbenches/native-phone-hr-leave-record.png)

![Leave balances](/images/workbenches/native-phone-hr-leave-balances.png)

![Leave types](/images/workbenches/native-phone-hr-leave-types.png)

The **Leave calendar** shows a month at a time, the headline figures and who is away today.

![Leave calendar](/images/workbenches/native-phone-hr-calendar.png)

## 5. Discipline

Disciplinary Queries, Suspensions and Terminations share one row of tabs.

- **Issue a query:** staff member, subject, what happened and severity are needed.
- **Decide** once the staff member has replied: **Record decision** (no action, dismissed, warning, final warning), **Decide: suspend** (pay, number of days and start date) or **Decide: terminate** (type, reason and dates).
- **Suspend staff** switches the account off until the suspension is **lifted**.
- **Complete exit** on a termination records clearance, the exit interview and the final payment.

![Disciplinary queries](/images/workbenches/native-phone-hr-disciplinary.png)

![A query ready for a decision](/images/workbenches/native-phone-hr-disciplinary-record.png)

![Suspensions](/images/workbenches/native-phone-hr-suspensions.png)

![Terminations](/images/workbenches/native-phone-hr-terminations.png)

## 6. Payroll

Payroll batches, Salary profiles and Pay heads share one row of tabs.

1. **Salary profile:** staff member, basic salary and effective date; add a line for each allowance or deduction, fixed or as a percentage.
2. **New batch:** pick the pay month and the days worked, then everyone with a salary profile or chosen staff.
3. Open the batch: **Generate payslips**, **Submit for approval**, **Approve** or **Reject**, then **Mark paid**: choose **Cash** or **Bank transfer**, and for a transfer the **bank** (without it the server refuses the payment). The payslips are listed under the batch.

![Payroll batches](/images/workbenches/native-phone-hr-payroll.png)

![New payroll batch](/images/workbenches/native-phone-hr-payroll-new.png)

![A payroll batch](/images/workbenches/native-phone-hr-payroll-record.png)

![Salary profiles](/images/workbenches/native-phone-hr-salary.png)

![A salary profile](/images/workbenches/native-phone-hr-salary-record.png)

![New salary profile](/images/workbenches/native-phone-hr-salary-new.png)

![Pay heads](/images/workbenches/native-phone-hr-payheads.png)

**Next:** staff see their payslip once the batch is approved.

## 7. Staff register and tracking

Staff Registry, Promotions, Qualifications, Trainings, Medical Exams, Follow-ups, the Tracking calendar, Reports and Master import share one row of tabs; swipe it sideways. Search by surname, first name or employee number.

![Staff registry](/images/workbenches/native-phone-hr-registry.png)

![A staff record](/images/workbenches/native-phone-hr-staff-record.png)

![Promotions](/images/workbenches/native-phone-hr-promotions.png)

![Qualifications](/images/workbenches/native-phone-hr-qualifications.png)

![Trainings](/images/workbenches/native-phone-hr-trainings.png)

![Medical exams](/images/workbenches/native-phone-hr-exams.png)

![Follow-ups](/images/workbenches/native-phone-hr-followups.png)

![Tracking calendar](/images/workbenches/native-phone-hr-tracking.png)

![HR reports](/images/workbenches/native-phone-hr-reports.png)

**Master import:** download the template, fill one row per staff member, choose the file, say what to do with staff already on file, then **Import**. If the file fails, nothing is imported.

![Master import](/images/workbenches/native-phone-hr-import.png)

## 8. Units, cadres and grade levels

![Units](/images/workbenches/native-phone-hr-units.png)

![Cadres](/images/workbenches/native-phone-hr-cadres.png)

![Grade levels](/images/workbenches/native-phone-hr-grades.png)

## On a tablet or computer

The same pages use the wider screen: the workspace menu stays at the side and lists become tables.

![HR leave requests on a tablet](/images/workbenches/native-tablet-hr-leave.png)

![HR payroll on a computer](/images/workbenches/native-desktop-hr-payroll.png)

## Still on the web

File attachments on qualifications, trainings and medical exams, and print layouts. Also on the web for now: the payroll **estimate by department or staff**, picking a promotion's **new grade level**, a unit's **head**, and a pay head's **liability account**.

For the whole people story told with figures (leave, discipline, exit and payroll), see [Act 6 of the playbook](/user-guides/playbook/hr-people-lifecycle).

## New in this release of the staff app

- **Leave balances → Initialise balances** gives everyone their yearly entitlement.
- **Payroll → a batch → Batch (CSV)** and **Staff registry → Staff register (CSV)** save the spreadsheet.
- **Qualifications** and **Trainings** have **Import** (use **Import template (CSV)** in the **Download** menu first).
- **Leave calendar** shows days when too many people are away, the busiest days and totals by department.
- **Create batch** asks what to do about staff who already have payroll that month (replace the Draft ones, skip the rest).
- **Suspend staff** and **Terminate staff** can cite an open disciplinary query.
