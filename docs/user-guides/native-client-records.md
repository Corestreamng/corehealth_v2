# Staff App: Health Records

All Encounters and the NHMIS monthly report in the staff app, with the same figures and rules as the web.

**Who uses it**

- **Health records and reception:** finding a visit.
- **Administrators and Health Records / Reception unit or department heads:** the NHMIS report. Other accounts see "Not available".

```mermaid
flowchart LR
    A[Choose the month] --> B[Compile] --> C{Figures right?}
    C -->|no| D[See the records / Adjust with a reason]
    D --> C
    C -->|yes| E[Verify] --> F[Lock] --> G[Print the form on the web]
```

## 1. All Encounters

**Where:** choose **Health Records**, then **All Encounters** (under **More** on a phone).

The page shows the last 30 days: headline figures, then the encounters. Search by surname, first name or file number.

![All Encounters](/images/workbenches/native-phone-encounters.png)

**Filter** sets the dates, status, clinic, doctor, HMO and whether the visit had lab, imaging or prescription requests, a referral, an admission request, or was a new patient.

![Filter encounters](/images/workbenches/native-phone-encounters-filter.png)

Tap an encounter to read it. **Analytics on web** opens the analytics tabs.

![One encounter](/images/workbenches/native-phone-encounter-record.png)

## 2. NHMIS monthly report

**Where:** **Health Records**, **NHMIS Monthly Report**.

1. Move to the month with the arrows.
2. **Compile** counts every figure from the records.
3. The form's five pages are the **Page 1** to **Page 5** tabs.

![NHMIS monthly report](/images/workbenches/native-phone-nhmis.png)

Tap a row to see its figures, total first. Each figure has two buttons: **records behind it** and **Adjust**.

![A row of the form](/images/workbenches/native-phone-nhmis-row.png)

The records list can be searched by patient, file number or detail.

![Records behind a figure](/images/workbenches/native-phone-nhmis-records.png)

**Adjust** takes the figure to report and a reason; leave the figure empty to return to the counted one. Rows the system cannot count are marked **Manual**.

**Next:** **Verify** a compiled month, then **Lock** it. A locked report cannot be recompiled or changed until it is unlocked. **Print form** opens the printable form on the web.

## 3. HR attachments

Qualifications, trainings, medical exams, leave requests (including your own) and disciplinary queries take a file: choose it in the form before saving. Open a saved certificate or report from its record.

![Adding a qualification with its document](/images/workbenches/native-phone-hr-attachment.png)
