# Public Page & Listing Settings

<span class="badge-role">ROLE GUARD: SUPERADMIN | ADMIN (Hospital Config)</span>

**Objective:** your facility's public welcome page, and everything that reads it (search engines, AI assistants, link previews on WhatsApp and social media), shows your correct name, address, phone numbers, services and accepted HMOs, taken from Hospital Config.

**Who:** the hospital administrator sets it up once. Nothing changes for clinical staff.

```mermaid
flowchart LR
    A["Hospital Config<br/>name, address, phones, logo,<br/>description, services"] --> B["Welcome page<br/>(public)"]
    B --> C["Search engines"]
    B --> D["AI assistants and link previews"]
    E["Staff and patient pages"] -. never listed .-> C
```

---

## 1. What is public and what is never public

| Public (search engines and AI can read it) | Never listed |
|---|---|
| The welcome page at your CoreHealth address | Login, every staff workspace, the patient portal |
| Your facility's name, address, phones, emails, logo and description | Patient records, results, bills, reports, exports |
| The names of your active services (no prices) | Documentation screenshots |
| On the CoreHealth demo only: the user guides and developer docs | Any page on a copy where listing is turned off |

Staff and patient pages tell search engines "do not list" on every visit. That is automatic and cannot be switched off.

---

## 2. Set up your facility (one time)

**Where:** sidebar **Administration → Hospital Config** → **Hospital & Branding** category.

1. **General Settings → Site Name:** the facility's full public name, as patients search for it (e.g. *Our Lady of Apostles Hospital, Jos*).
2. **General Settings → Description:** two or three sentences on what the facility does and where. This becomes the summary Google and AI assistants show. If it is left empty or just repeats the name, CoreHealth writes one from your services.
3. **Contact Information:** the full street address including the city, the phone numbers (separate several with commas; call buttons use the first) and the email.
4. **Branding → Logo:** used in search results and when the page is shared on WhatsApp or social media.
5. **Services:** keep the Lab, Imaging, Consultation and Procedure service lists current and switch off services you no longer offer. The public page lists them automatically.

![Search Engines & AI settings in Hospital Config](/images/workbenches/public-hospital-config.png)

---

## 3. Listing settings

**Where:** **Hospital Config → Branding** card, the **Search Engines & AI** block under **Show Branded Homepage**.

| Setting | Required? | What it does |
|---|---|---|
| **Let search engines and AI assistants list this site** | On by default | Turn **off** on test, training and backup copies so they never compete with the real site. |
| **Facility Website** | Optional | Only if the facility has its own website besides CoreHealth (for example the EMR runs at `yourhospital.com/emr`). Search engines then treat that website as the facility's main page. |
| **Google Search Console Code** | Optional | Paste the code (or the whole `<meta …>` tag) Google gives you when you add the site to Search Console. |
| **Bing Webmaster Code** | Optional | The same for Bing Webmaster Tools. |

Press **Save Hospital & Branding**.

---

## 4. What visitors, Google and AI see

The branded welcome page carries a **Services** section built from your service list, and its **Frequently Asked Questions** are answered from your own details: where you are, how to contact you and book, which clinics, tests, scans and procedures you offer, and which HMOs you accept (from the active HMO list; Self/Private is left out). A question whose details are missing is simply not shown, so fill Contact Information completely. The footer shows that the facility runs on CoreHealth EMR.

![Services taken from the facility's own service list](/images/workbenches/public-facility-services.png)

![Questions answered from the facility's own details](/images/workbenches/public-facility-faq.png)

Behind the page, CoreHealth publishes three files at your address (the links are shown under the settings):

- `/robots.txt`: tells crawlers what they may read.
- `/sitemap.xml`: the list of public pages.
- `/llms.txt`: a plain summary written for AI assistants.

---

## 5. Registering with search providers (optional)

1. **Google Search Console** (search.google.com/search-console): add your CoreHealth address, paste the code into Hospital Config, verify, then submit `/sitemap.xml`.
2. **Bing Webmaster Tools** (bing.com/webmasters): the same, or import from Google Search Console.
3. **Google Business Profile:** claim or create the facility's profile with the same name, address and phone as Hospital Config, and put your CoreHealth (or Facility Website) address in the *Website* field. This is what puts the facility on Google Maps.
4. If the facility has its own website, link to the CoreHealth address from it and add the line `Sitemap: <your CoreHealth address>/sitemap.xml` to that website's `robots.txt`.

---

## 6. The CoreHealth demo

On the CoreHealth demo (`corehealth.corestream.ng`, the copy that shows the non-branded page), the same switches apply, plus:

- the page lists every module with a link to its guide, the facilities that run CoreHealth, and questions and answers about the product, with CorestreamNG's contact details;
- **Try a live demo** opens the sign-in page with one-tap demo logins for every role ([Try the Live Demo](/user-guides/try-the-demo));
- the sitemap lists every documentation page, and `/llms-full.txt` holds the full text of the guides.

![Modules with their guides](/images/workbenches/public-product-modules.png)

![Facilities running CoreHealth](/images/workbenches/public-product-facilities.png)

![Questions and answers about CoreHealth](/images/workbenches/public-product-faq.png)

**Handover:** nothing to hand over. Search engines revisit on their own; most changes show within days to a few weeks.

👉 [Developer specification](/developer/public-pages) · [Hospital Config fields](/developer/public-pages#_3-hospital-config-fields)
