# Public Pages & Metadata: Specification

User guide: [Public Page & Listing Settings](/user-guides/public-page-settings). Related: [Demo Mode](/developer/demo-mode).

Every install has exactly one public page (the welcome page at `/`) plus a few machine-readable files. Everything else (sign-in, workspaces, patient portal, APIs, exports) is private and marked so. This page specifies what each kind of install publishes, where the data comes from, and the rules that keep it accurate.

## 1. Install kinds

The kind is decided by Hospital Config, read with `appsettings()`: `show_branded_homepage` (null counts as branded).

| | Product install (non-branded) | Facility install (branded, the default) |
|---|---|---|
| Example | `https://corehealth.corestream.ng` (`config('seo.product_url')`) | `skane.corestream.ng`, `drg-emr.corestream.ng`, `hopehillmedicals.com.ng/emr`, on-premise installs |
| Welcome page | CoreHealth EMR by CorestreamNG: product, modules, facilities, FAQ, demo | The facility: services, contacts, FAQ, sign-in |
| Contact details shown | CorestreamNG's (`config('seo.vendor')`) | The facility's own (Hospital Config), and nothing when a field is empty |
| Structured data (JSON-LD) | `Organization`, `Brand`, `WebSite`, `SoftwareApplication`, `ItemList` of facilities, `FAQPage` | `MedicalOrganization` + `Hospital` / `DiagnosticLab` / `MedicalClinic`, `availableService`, `WebSite`, `SoftwareApplication` (with the `Brand`), `FAQPage` |
| `/docs/` | Served and listed | Served for staff, marked `noindex`; each page's canonical is the product copy |
| Demo logins | Yes ([Demo Mode](/developer/demo-mode)) | Never |

The product page rendered anywhere else (another host, or a `?branded=0` / `?demo=` preview) is `noindex, follow` with the product URL as canonical.

## 2. Code map

| Piece | Path |
|---|---|
| Facts, FAQs, JSON-LD, titles, service and HMO lists | `App\Services\Seo\SeoService` |
| `GET /robots.txt`, `/sitemap.xml`, `/llms.txt`, `/llms-full.txt`, `/brand/{logo\|favicon}` | `App\Http\Controllers\SeoController` (routes `seo.*`, outside `auth`) |
| `X-Robots-Tag: noindex, nofollow` on every response except the public paths | `App\Http\Middleware\AddRobotsTag` (global middleware) |
| `<head>` metadata | `resources/views/partials/_seo_head.blade.php` |
| Product facts: vendor, social profiles, facility list | `config/seo.php` |
| Docs canonical, per-page description, titles, logo | `docs/.vitepress/config.mjs` |
| Docs clean URLs | `public/.htaccess` (Apache), `docker/nginx.conf` (`try_files $uri $uri.html`) |

`public/robots.txt` must not exist: the web server would serve it before Laravel.

## 3. Hospital Config fields

Additive, nullable columns on `application_status` (migration `2026_12_03_120000_add_seo_settings_to_application_status`):

| Column | Type | Meaning |
|---|---|---|
| `seo_indexable` | boolean, null = on | Off: `robots.txt` is `Disallow: /`, the sitemap is empty, every response is `noindex`. For staging, training and backup copies. |
| `seo_facility_website` | URL | The facility's own website. Becomes the `MedicalOrganization` `url`; the CoreHealth address goes in `sameAs`. |
| `seo_google_verification` | string | Site-verification token (a pasted `<meta>` tag is accepted; its `content` is kept). |
| `seo_bing_verification` | string | Same, `msvalidate.01`. |

Existing fields used: `site_name`, `description`, `contact_address` (the city is detected for titles and `addressLocality`), `contact_phones` and `contact_emails` (comma lists; the first is used for `tel:` and `telephone`), `logo`, `favicon`, `hos_color`, the service category IDs, and the active HMO list.

## 4. Welcome page content

**Product install.** Hero, features, a **Modules** grid (each links to its guide), **Facilities running CoreHealth** (from `config('seo.facilities')`), the product FAQ (`productFaq()`), and the footer with CorestreamNG's address, email and phone. "Try a live demo" opens the sign-in page at the demo logins.

**Facility install.** Hero with the facility's name, a **Services** section, the facility FAQ (`facilityFaq()`), contacts, and a footer naming the system it runs on with the CoreHealth EMR badge.

Facility FAQ questions are generated, and each appears only when its data exists:

| Question | Source |
|---|---|
| Where is the facility? | `contact_address` |
| How do I contact it? | `contact_phones`, `contact_emails` |
| How do I book? | first phone, address |
| Which clinics / tests / scans / procedures? | active services in the four configured categories (`facilityServices()`) |
| Which HMOs are accepted? | active HMOs, Self/Private excluded (`facilityHmos()`) |
| How do I get results? Does it keep electronic records? | fixed wording |

## 5. Brand assets

| File | Use |
|---|---|
| `public/images/brand/corehealth-emr-lockup.png` (and `-dark`) | Horizontal logo: product header and footer, facility "Powered by" badge |
| `public/images/brand/corehealth-emr-logo-512.png` | Square logo: `Brand.logo`, `SoftwareApplication.image` |
| `public/images/brand/favicon-32.png`, `corehealth-mark-192.png`, `apple-touch-icon.png` | Icons on the product page |
| `public/images/corehealth-og.png` (1200×630) | Share card (`og:image`, `twitter:image`) |
| `public/images/corehealth-screenshot.png` | `SoftwareApplication.screenshot` |
| `docs/public/brand/*` | The same logos for the docs (served at `/docs/brand/`) |
| `resources/brand/` | Full-resolution masters |

The docs use the same logo in the top bar (light and dark versions) and on the home page:

![Docs with the CoreHealth EMR logo](/images/workbenches/public-docs-logo.png)

A facility page uses its own Hospital Config logo and favicon (served at `/brand/logo`, `/brand/favicon`, because structured data cannot use `data:` URIs).

## 6. Rules

- **Names, never prices.** Service lists show active services only (`status = 1`), cleaned by `cleanServiceName()` (ward and price variants, doctors' names and billing-only items removed), cached for one hour per database.
- **Structured data = visible text.** Every FAQ in JSON-LD is rendered on the page; the page, JSON-LD and `/llms.txt` share one list.
- **Facility answers come from data.** Nothing is claimed that Hospital Config or the catalogue doesn't hold (no hours, no 24/7, no wards unless configured).
- **Product name.** Always "CoreHealth EMR by CorestreamNG" in titles, metadata and generated text.
- **Docs screenshots** are excluded from image indexes (`Disallow: /docs/images/`).
- **Docs 404s are real 404s** and the docs route refuses `..` and null bytes.
- **A new public route** must be added to `AddRobotsTag::PUBLIC_PATHS` and, if it should be listed, to the sitemap.

## 7. Adding a facility

1. Install CoreHealth and fill Hospital Config.
2. Add it to `config('seo.facilities')`: `name`, `short`, `type` (`Hospital`, `DiagnosticLab`, `MedicalClinic`), `city`, `region`, `address`, `deployment`, `url` (public address, or `null` on-premise), `website`.
3. Deploy the product install.
4. For an install in a subfolder (`/emr`), the domain's root `robots.txt` must carry `Sitemap: https://domain/emr/sitemap.xml`.

## 8. Deployment checks

1. `php artisan migrate`; `php artisan route:cache` if routes are cached; `npm run docs:build` on the product install.
2. `APP_DEBUG=false`; `APP_URL` is the public `https://` address.
3. `/robots.txt`, `/sitemap.xml`, `/llms.txt` answer 200; a clean docs URL (`/docs/user-guides/workbenches/pharmacy`) answers 200.
4. Hospital Config: name, description, address with city, phones, email, logo.
5. Verification tokens entered if the site is registered with webmaster tools; validate with the Rich Results Test.

## 9. Tests

`tests/Feature/Seo/SeoDiscoverabilityTest.php`: both install kinds (titles, canonical, JSON-LD, FAQ text visible and equal to the schema, vendor versus facility contact details, the logo and brand), robots/sitemap/llms, previews `noindex`, the indexing switch, `X-Robots-Tag` on staff and API responses, docs path safety and 404s, brand images. `tests/Feature/Homepage/WelcomePageTest.php`: both welcome pages render.
