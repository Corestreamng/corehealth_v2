# Try the Live Demo

<span class="badge-role">PUBLIC: no account needed (CoreHealth demo only)</span>

**Objective:** anyone (a hospital evaluating CoreHealth, a new staff member, a trainer, or an AI assistant) can open the live CoreHealth EMR demo and work in any role's workspace within seconds, without signing up.

**Where:** the CoreHealth demo at `https://corehealth.corestream.ng`. Facility installs never offer demo logins.

```mermaid
flowchart LR
    A["Welcome page<br/>Try a live demo"] --> B["Sign-in page<br/>pick a role"]
    B --> C["That role's workspace<br/>(same menus a real user gets)"]
    C --> D["Midnight<br/>demo resets"]
```

---

## 1. Open the demo

On the welcome page, press **Try a live demo** (under the main headline), or **Try the live demo, one tap per role** at the bottom of the page. Both open the sign-in page at the demo logins.

![Try a live demo on the welcome page](/images/workbenches/demo-try-button.png)

---

## 2. Pick a role

The **Try CoreHealth EMR: pick a role** panel sits at the top of the sign-in card. Each button signs you straight in with that role's workspace.

![Demo logins on the sign-in page](/images/workbenches/demo-logins.png)

| Role | What you can try |
|---|---|
| Super Admin | Every workspace, Hospital Config, users and roles |
| Hospital Admin | Every clinical and business workspace, administration |
| Receptionist | Registration, patient search, queues and appointments |
| Doctor | Consultations, prescriptions, lab and imaging orders, AI scribe |
| Nurse | Vitals, wards, medication charts and injections |
| Pharmacist | Prescription queue, dispensing and pharmacy stock |
| Lab Scientist | Sample collection, result entry and approval |
| Radiologist | Imaging requests, reports and approval |
| Cashier / Biller | Bills, payments, receipts and patient accounts |
| Accountant | General ledger, journals, financial statements |
| HMO Executive | HMO approvals, claims and remittances |
| Store Keeper | Inventory, requisitions, batches and expiry |
| Maternity | Antenatal care, labour, delivery and child health |
| Theatre / Surgery | Theatre bookings, operation notes and surgical billing |
| Mortuary | Body intake, storage and release |
| HR Manager | Staff records, leave, payroll and appraisals |
| Auditor | Audit trail, record views and changes |

On a phone the roles show two to a row; scroll down for the rest.

![Demo logins on a phone](/images/workbenches/demo-logins-phone.png)

---

## 3. Work in the workspace

You land on the dashboard with exactly the menus a real user in that role sees. Try the full journey by switching roles: register a patient as **Receptionist**, consult as **Doctor**, dispense as **Pharmacist**, take payment as **Cashier / Biller**. To switch, use **Logout** at the bottom of the menu and pick another role.

![Signed in as the demo receptionist](/images/workbenches/demo-signed-in.png)

---

## 4. Typing the login instead (and the staff app)

Open **Prefer to type it? Demo emails and password** under the role buttons. Every demo account uses the same password, shown there, with emails such as `doctor@demo.corestream.ng`. The same email and password sign in to the **CoreHealth staff app** on phones, tablets and desktops: enter `https://corehealth.corestream.ng` as the **Server Address**.

Tools and AI assistants can read the list at `/demo-accounts.json`.

---

## 5. What to know about the demo data

- **Patients and staff are not real.** Names, phone numbers, emails, addresses, next of kin and HMO numbers are fictional, and every patient keeps the same fictional identity on every screen.
- **Everything resets at midnight.** Patients you register, bills, results and settings you change are cleared, and every demo account is restored.
- **Shared accounts.** Other visitors may be using the same role at the same time.
- The demo cannot be switched to a facility's branded page from inside the demo.

**Handover:** when you are ready for your own installation, use **Book a demo** or **Start free** on the welcome page to reach the CorestreamNG team.

👉 [Developer specification](/developer/demo-mode) · [Public Page & Listing Settings](/user-guides/public-page-settings)
