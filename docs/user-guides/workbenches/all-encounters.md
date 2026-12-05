# All Encounters

Every consultation in the hospital in one place: find an encounter, see what was ordered, and follow the figures for clinics, doctors and revenue.

**Who uses it**

- **Health records and reception:** finding a visit and opening the patient's record.
- **Doctors:** their own encounters, productivity and revenue.
- **Administrators and accounts:** clinic analytics, doctor productivity, revenue and patient insights.

```mermaid
flowchart LR
    A[Open All Encounters] --> B[Choose a period]
    B --> C[Narrow with Filters]
    C --> D[Open an encounter]
    D --> E[Open the patient record]
    B --> F[Analytics tabs]
```

## 1. Find an encounter

**Where:** sidebar, **Health Records**, **All Encounters**. The page opens on the **Encounters** tab for the last 30 days.

- Pick a period with **Today**, **Yesterday**, **7 days**, **30 days**, **This month**, **Last month** or **This year**, or set the two dates. The page updates by itself.
- The cards above the tabs show the total, active and completed encounters, patients, new patients (first ever visit) and, for finance roles and doctors, the amount billed.
- Type in **Search** for a surname, first name or file number.

![Encounter list](/images/workbenches/encounters-list.png)

## 2. Narrow the list

Tap **Filters** to choose a clinic, doctor, HMO or status, and the tags **Lab**, **Imaging**, **Rx**, **Referral**, **Admitted** or **New Patient**. The number on the button shows how many are set; **Clear** removes them all and returns to the last 30 days.

![Filters](/images/workbenches/encounters-filters.png)

## 3. Open an encounter

The eye button opens the encounter: patient, doctor, clinic, times, and what was requested. The card button beside it opens the patient's record. Doctors see only their own encounters.

![One encounter](/images/workbenches/encounters-record.png)

**Next:** clinical follow-up happens from the patient record.

## 4. Analytics

Each tab uses the same period and filters and loads when you open it.

- **Consultation Log Book:** consultations, paid amounts and HMO claims per clinician and clinic.
- **Overview:** headline figures, daily trend, HMO against private, busiest clinics.

![Overview](/images/workbenches/encounters-overview.png)

- **Clinic Analytics** (administrators and accounts): volume, completion, duration and orders per clinic.

![Clinic analytics](/images/workbenches/encounters-clinics.png)

- **Doctor Productivity**, **Revenue & Billing** and **Patient Insights** follow your role.

## 5. Export and print

**Export** and **Print** at the top use the current filters. The buttons above the table copy or save the rows on screen.

## In the staff app

See [Staff App: Health Records](/user-guides/native-client-records).
