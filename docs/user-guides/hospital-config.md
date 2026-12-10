# Hospital Configuration Guide

<span class="badge-role">ROLE GUARD: SUPERADMIN | ADMIN</span>

**Objective:** Configure facility identity, clinical workflows, order auto-billing, diagnostics/pharmacy rules, printing, email/chat, AI & LLM gateways, external integrations, and system backups from one searchable workspace — saving each category independently without risking unintended changes elsewhere.

```mermaid
flowchart LR
    A["Open Administration → Hospital Config"] --> B{"Find Setting"}
    B -->|"Browse"| C["Pick 1 of 9 Categories"]
    B -->|"Search (/ or Ctrl+K)"| D["Live Cross-Category Filter"]
    C --> E["Edit Fields in Category"]
    D --> E
    E --> F["Click Save &lt;Category&gt;"]
    F --> G["Only That Category Saved &amp; Cache Cleared"]
```

---

## 1. Category Navigation & Live Search

**Where:** Sidebar **Administration → Hospital Config** (and in the CoreHealth Staff App under **Administration → Hospital Config**).

* **Category Rail:** Settings are organized into 9 domain categories on the left (horizontal strip on mobile).
* **Live Search:** Type any keyword (such as `auto bill`, `smtp`, `wecare`, or `consent`) into the search box at the top (shortcut `/` or `Ctrl+K`). Matching settings across all 9 categories appear immediately with their category badge.
* **Independent Saving:** Each category has its own **Save `<Category>`** bar at the bottom. Updating **Billing, Orders & Walk-In** never resets toggles in **Email & Notifications** or **Clinical & Admissions**.

<!-- Screenshot placeholder: capture hospital-config-overview.png via `make screenshots` once local server is running -->

---

## 2. The 9 Configuration Categories

### 2.1 Hospital & Branding
**Where:** **Hospital Config → Hospital & Branding**

* **General Settings:** Site Name *(required)*, Site Abbreviation, Version, Default Dashboard Experience (*Operational Cockpit* vs *Classic Operations*), Notification Sound, Description, Header Text, Footer Text.
* **Contact Information:** Address, Phones, Emails, Social Links.
* **Branding, Public Page & SEO:** Logo, Favicon, Primary Theme Color, **Show Branded Homepage**, and Search Engines & AI listing controls.

![Hospital and Branding category in Hospital Config](/images/workbenches/public-hospital-config.png)

### 2.2 Clinical & Admissions
**Where:** **Hospital Config → Clinical & Admissions**

* **Clinical Workflows:** Go Online (DHIS2/SuperAdmin sync), Treatment Plans (enable/require), Require Diagnosis, Doctor Full Admission/Discharge, Nurse & Midwife Admit/Discharge permissions, and Doctor/Surgeon Procedure Pricing.
* **Time Windows & Encounter Policy:** Consultation Cycle Duration (hours), Note Edit Window (minutes), Result Edit Duration (minutes), and Strict Encounter Navigation.
* **Emergency Intake Access:** Per-department toggles (Reception, Nursing, Doctors, Pharmacy, Laboratory, Imaging, Billing, HMO).
* **Procedure Consent Template:** Rich-text HTML consent template with click-to-copy placeholders (`{patient_name}`, `{procedure_name}`, `{hospital_name}`, `{doctor_name}`, `{date}`).

### 2.3 Billing, Orders & Walk-In
**Where:** **Hospital Config → Billing, Orders & Walk-In**

* **Order Billing & Receivables:**
  * **Lab Requests Require Billing** (turn **off** to auto-bill lab orders at creation and skip the Lab Billing queue).
  * **Imaging Requests Require Billing** (turn **off** to auto-bill imaging orders at creation and skip the Imaging Billing queue).
  * **Prescriptions Require Billing** (turn **off** so prescribers enter pack quantities and prescriptions auto-bill at creation).
  * **Nursing & Maternity Billing Mode:** *Sheet Mode* vs *Tabbed Mode*.
  * **Auto Daily Bed Billing** and **Audit Staff & Organisation Bills Before They Become Receivables**.
* **Walk-In Sales Configuration:** Role toggles (Billers, Receptionists) and departmental toggles (Lab, Imaging, Pharmacy Products, Procedures, Free-Form).
* **Service Categories:** Category IDs for Bed, Investigation, Consultation, Nursing, Misc, Imaging, Morgue, Registration, and Procedure.

<!-- Screenshot placeholder: capture hospital-config-billing.png via `make screenshots` once local server is running -->

### 2.4 Lab, Imaging & Pharmacy
**Where:** **Hospital Config → Lab, Imaging & Pharmacy**

* **Result Approval Workflow:** Lab Results Require Approval, Imaging Results Require Approval, and NHMIS Results Outcome Tracking.
* **Result Entry & Self-Approval:** Doctor/Nurse result entry and self-approval permissions for Lab and Imaging.
* **Prescription Dosage & Pharmacy Dispensing:** Enable Structured Dose Entry, Default Dose Mode (*Structured* vs *Simple Note*), Allow Piece Sale, and Allow Halve Sale.

### 2.5 Printing & Localization
**Where:** **Hospital Config → Printing & Localization**

* **Localization:** System Language, Currency Symbol, and System Timezone.
* **Printing:** Thermal Printer Paper Width (`XP-58`, `58 mm`, `76 mm`, `80 mm`, `112 mm`) with live width preview, and **Show Dose, Frequency & Duration on Product/Pharmacy Receipts**.

### 2.6 Email & Notifications
**Where:** **Hospital Config → Email & Notifications**

* **Email / SMTP:** Host, Port, Username, Password, Encryption (`TLS`/`SSL`), From Address, From Name, and Appointment Email Notifications for Doctors and Patients.
* **Internal Chat & Live Support:** Chat Enabled, Group Chat Enabled, and Tawk.to support widget.

### 2.7 AI & LLM Gateway
**Where:** **Hospital Config → AI & LLM Gateway**

* **Gateway & Provider API Keys:** Active provider (`Gemini`, `Anthropic`, `OpenAI`, `Ollama`, `Hugging Face`), global AI master switch, encrypted API keys, and default models.
* **Patient Summary & Clinical AI Controls:** History scope limits, voice narration speed, Floating AI Wand, Speech Dictation, AI Summary button, Note Polishing, and Auto-Open Summary.
* **RAG & System Prompts:** Chunk size/overlap, Top K, similarity threshold, cache TTL, and customizable prompts for Patient Summary, Note Polishing, Clinical Scribe Studio, and Taxonomy Translation.

<!-- Screenshot placeholder: capture hospital-config-ai.png via `make screenshots` once local server is running -->

### 2.8 Integrations & SDK
**Where:** **Hospital Config → Integrations & SDK**

* **WeCare247 Telehealth:** Master sync toggle, inbound credentials, outbound URL/Facility ID/API Key, encounter/lab sync policies, and live **Test Connection** probe.
* **DHIS2 & CoreHMS SuperAdmin:** DHIS2 API/Program/Tracked Entity Attribute mappings, SuperAdmin URL/credentials, and legacy Client ID/Secret.
* **Partner EMR SDK & AI Scribe Management:** KPI summary, Registered Clients (register, `.env` snippet, rotate secret, activate/deactivate, delete), Active Session Tokens (revoke), Scribe Sign-offs, and LLM Token Telemetry.

<!-- Screenshot placeholder: capture hospital-config-integrations.png via `make screenshots` once local server is running -->

### 2.9 System & Backups
**Where:** **Hospital Config → System & Backups**

* **System Status & Diagnostics:** System Active and Debug Mode switches.
* **Automated Daily Backup Settings:**
  * **Enable Automated Daily Database Backup:** Turn off to stop the daily pseudo-cron dump into `storage/app/backups/corehealth`.
  * **Enable Backup Compression:** Compress dumps as `.sql.gz`.
  * **Auto-Prune Old Backups** & **Backup Retention Period (Days):** Automatically remove local backups older than the configured days (default `7`; `0` keeps all).
  * **Replicate to Mounted External Drives:** Copy daily backups to detected external drives.

---

## 3. Downstream Handover
Changes saved in any category clear the application settings cache immediately. Staff workbenches, mobile staff apps, receipt printers, and order-billing observers pick up the updated behavior on the next request.
