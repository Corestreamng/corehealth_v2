<?php

namespace App\Services\Seo;

use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * One source for everything search engines and AI assistants read about this install:
 * the welcome page's meta tags and JSON-LD, robots.txt, sitemap.xml and llms.txt.
 *
 * Two kinds of install:
 *  - the product site (non-branded welcome page): CoreHealth EMR by CorestreamNG, canonical at config('seo.product_url');
 *  - a facility (branded welcome page): the hospital, described from Hospital Config and its service catalogue.
 */
class SeoService
{
    protected ?object $settings;

    public function __construct()
    {
        $settings = appsettings();
        $this->settings = is_object($settings) ? $settings : null;
    }

    // ------------------------------------------------------------------ install identity

    /** The install's own default: branded (facility) unless Hospital Config turns it off. */
    public function brandedByDefault(): bool
    {
        $value = $this->settings->show_branded_homepage ?? null;

        return $value === null ? true : (bool) $value;
    }

    public function isProductSite(): bool
    {
        return !$this->brandedByDefault();
    }

    /** Hospital Config switch (null = never set = indexable). Turn it off on staging and training copies. */
    public function indexable(): bool
    {
        $value = $this->settings->seo_indexable ?? null;

        return $value === null ? true : (bool) $value;
    }

    /** Root URL of this install, without a trailing slash (handles installs in a subfolder such as /emr). */
    public function root(): string
    {
        return rtrim(url('/'), '/');
    }

    public function productUrl(): string
    {
        return (string) config('seo.product_url');
    }

    public function isProductHost(): bool
    {
        return Str::lower($this->root()) === Str::lower($this->productUrl());
    }

    /**
     * Canonical URL and robots directive for the welcome page as rendered.
     * A view forced by ?branded= / ?demo= is a preview: never indexed, canonical to where that content lives.
     *
     * @return array{canonical: string, robots: string}
     */
    public function homeIndexing(Request $request, bool $showingBranded): array
    {
        $forced = $request->has('branded') || $request->has('demo');
        $productView = !$showingBranded;

        $canonical = $productView ? $this->productUrl() . '/' : $this->root() . '/';
        $indexable = $this->indexable() && !$forced && $showingBranded === $this->brandedByDefault();

        // The product page served anywhere but the product host is a copy of the product site.
        if ($productView && !$this->isProductHost()) {
            $indexable = false;
        }

        return [
            'canonical' => $canonical,
            'robots' => $indexable
                ? 'index, follow, max-image-preview:large, max-snippet:-1'
                : 'noindex, follow',
        ];
    }

    // ------------------------------------------------------------------ titles and descriptions

    public function productTitle(): string
    {
        return 'CoreHealth EMR by CorestreamNG | Hospital Management System';
    }

    public function productMetaDescription(): string
    {
        return 'CoreHealth EMR by CorestreamNG: AI-powered hospital management system for Nigeria and Africa. '
            . 'Records, lab, pharmacy, billing, HMO/NHIS, accounting and NHMIS. Try the live demo.';
    }

    public function productImageUrl(): string
    {
        return $this->productUrl() . '/images/corehealth-og.png';
    }

    /** A screenshot of the CoreHealth EMR product page (structured data `screenshot`). */
    public function productScreenshotUrl(): string
    {
        return $this->productUrl() . '/images/corehealth-screenshot.png';
    }

    /** The official CoreHealth EMR logo (square, 512 px) on the product site. */
    public function productLogoUrl(): string
    {
        return $this->productUrl() . '/images/brand/corehealth-emr-logo-512.png';
    }

    public function facilityTitle(): string
    {
        $title = $this->facilityName();
        if ($this->facilityCity() && !Str::contains(Str::lower($title), Str::lower($this->facilityCity()))) {
            $title .= ', ' . $this->facilityCity();
        }
        $groups = array_keys($this->facilityServices());
        $short = [
            'Consultations and specialist clinics' => 'Specialist Clinics',
            'Laboratory tests' => 'Laboratory',
            'Imaging and radiology' => 'Imaging',
            'Procedures' => 'Procedures',
        ];
        $tail = implode(', ', array_slice(array_map(fn ($g) => $short[$g] ?? $g, $groups), 0, 3));

        return $tail !== '' ? $title . ' | ' . $tail : $title;
    }

    public function facilityMetaDescription(): string
    {
        return Str::limit($this->facilityDescription(), 158, '…');
    }

    // ------------------------------------------------------------------ facility facts

    public function facilityName(): string
    {
        return (string) ($this->settings->site_name ?? config('app.name', 'CoreHealth'));
    }

    public function facilityAddress(): ?string
    {
        $address = trim((string) ($this->settings->contact_address ?? ''));

        return $address !== '' ? $address : null;
    }

    /** @return string[] */
    public function facilityPhones(): array
    {
        return $this->splitList($this->settings->contact_phones ?? '');
    }

    /** @return string[] */
    public function facilityEmails(): array
    {
        return $this->splitList($this->settings->contact_emails ?? '');
    }

    public function facilityDescription(): string
    {
        $description = trim((string) ($this->settings->description ?? ''));
        if (strlen($description) > 35 && $description !== $this->facilityName()) {
            return $description;
        }

        $short = [
            'Consultations and specialist clinics' => 'specialist clinics',
            'Laboratory tests' => 'laboratory tests',
            'Imaging and radiology' => 'imaging and scans',
            'Procedures' => 'procedures',
        ];
        $groups = array_map(fn ($g) => $short[$g] ?? Str::lower($g), array_keys($this->facilityServices()));
        $where = $this->facilityCity() && !Str::contains(Str::lower($this->facilityName()), Str::lower($this->facilityCity()))
            ? ' in ' . $this->facilityCity() : '';
        $offer = $groups ? ': ' . $this->humanList($groups) : '';

        return $this->facilityName() . $where . $offer . '. Electronic medical records on CoreHealth.';
    }

    public function facilityCity(): ?string
    {
        $address = (string) $this->facilityAddress();
        foreach (['Jos', 'Abuja', 'Lagos', 'Kaduna', 'Kano', 'Port Harcourt', 'Ibadan', 'Enugu', 'Benin', 'Bauchi', 'Makurdi', 'Lafia'] as $city) {
            if ($address !== '' && preg_match('/\b' . preg_quote($city, '/') . '\b/i', $address)) {
                return $city;
            }
        }

        return null;
    }

    /** The facility's own website when CoreHealth runs beside it (Hospital Config). */
    public function facilityWebsite(): ?string
    {
        $site = trim((string) ($this->settings->seo_facility_website ?? ''));

        return $site !== '' ? rtrim($site, '/') : null;
    }

    /** @return array{google: ?string, bing: ?string} Search Console and Bing Webmaster ownership codes. */
    public function verificationCodes(): array
    {
        $clean = function ($value): ?string {
            $value = trim((string) $value);
            if (preg_match('/content=["\']([^"\']+)["\']/', $value, $m)) {
                $value = $m[1];
            }

            return $value !== '' ? $value : null;
        };

        return [
            'google' => $clean($this->settings->seo_google_verification ?? null),
            'bing' => $clean($this->settings->seo_bing_verification ?? null),
        ];
    }

    public function hasLogo(): bool
    {
        return !empty($this->settings->logo);
    }

    public function logoUrl(): ?string
    {
        return $this->hasLogo() ? $this->root() . '/brand/logo?v=' . substr(md5((string) $this->settings->logo), 0, 8) : null;
    }

    public function faviconUrl(): ?string
    {
        return !empty($this->settings->favicon)
            ? $this->root() . '/brand/favicon?v=' . substr(md5((string) $this->settings->favicon), 0, 8)
            : null;
    }

    /** Raw logo or favicon bytes and their mime type, decoded from Hospital Config. */
    public function brandImage(string $which): ?array
    {
        $raw = (string) ($which === 'favicon' ? ($this->settings->favicon ?? '') : ($this->settings->logo ?? ''));
        if ($raw === '') {
            return null;
        }
        if (str_starts_with($raw, 'data:')) {
            $raw = (string) substr($raw, (int) strpos($raw, ',') + 1);
        }
        $bytes = base64_decode($raw, true);
        if ($bytes === false || $bytes === '') {
            return null;
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) ?: 'image/jpeg';
        if (!str_starts_with($mime, 'image/')) {
            return null;
        }

        return ['bytes' => $bytes, 'mime' => $mime];
    }

    /**
     * The facility's active clinical services, grouped for the public page (names only, never prices).
     *
     * @return array<string, string[]> group label => service names
     */
    public function facilityServices(): array
    {
        $key = 'seo_facility_services_' . md5((string) DB::connection()->getDatabaseName());

        return Cache::remember($key, 3600, function () {
            $groups = [
                'Consultations and specialist clinics' => (int) ($this->settings->consultation_category_id ?? 1),
                'Laboratory tests' => (int) ($this->settings->investigation_category_id ?? 2),
                'Imaging and radiology' => (int) ($this->settings->imaging_category_id ?? 6),
                'Procedures' => (int) ($this->settings->procedure_category_id ?? 8),
            ];

            $out = [];
            foreach ($groups as $label => $categoryId) {
                if ($categoryId <= 0) {
                    continue;
                }
                $names = Service::query()
                    ->where('category_id', $categoryId)
                    ->where('status', 1)
                    ->orderBy('service_name')
                    ->pluck('service_name')
                    ->map(fn ($name) => $this->cleanServiceName((string) $name))
                    ->filter(fn ($name) => $name !== '')
                    ->unique(fn ($name) => Str::lower($name))
                    ->take(150)
                    ->values()
                    ->all();
                if ($names) {
                    $out[$label] = $names;
                }
            }

            return $out;
        });
    }

    // ------------------------------------------------------------------ questions and answers

    /** @return array<int, array{q: string, a: string}> */
    public function productFaq(): array
    {
        $facilities = collect(config('seo.facilities', []))->pluck('name')->all();
        $vendor = config('seo.vendor');

        return [
            ['q' => 'What is CoreHealth?', 'a' => config('seo.product.description')],
            ['q' => 'Who makes CoreHealth?', 'a' => 'CoreHealth EMR is built and supported by ' . $vendor['name'] . ' (' . $vendor['brand'] . '), a technology company in ' . $vendor['city'] . ', ' . $vendor['region'] . ', Nigeria (' . $vendor['url'] . ').'],
            ['q' => 'How do I contact CorestreamNG about CoreHealth?', 'a' => 'Call ' . $vendor['phone_display'] . ', email ' . $vendor['email'] . ', or use the contact form at ' . $vendor['contact_url'] . '. CorestreamNG is based in ' . $vendor['city'] . ', ' . $vendor['region'] . ', Nigeria.'],
            ['q' => 'Which hospitals use CoreHealth?', 'a' => 'CoreHealth runs at ' . $this->humanList($facilities) . ', among other facilities. Each facility has its own branded installation.'],
            ['q' => 'Can I try a live demo of CoreHealth?', 'a' => 'Yes, with no sign-up. Open ' . $this->productUrl() . '/login and tap a role (doctor, nurse, receptionist, pharmacist, lab scientist, cashier, accountant, HMO, admin and more) to sign in to the live demo with that role\'s workspace. Patient details there are fictional or masked and the demo resets every midnight. The full user and developer documentation is at ' . $this->productUrl() . '/docs/.'],
            ['q' => 'What does CoreHealth cover?', 'a' => 'Reception and patient records, triage and queues, doctors\' consultations, prescriptions and orders, nursing and vital signs, maternity (antenatal, labour and child health), theatre and surgery, laboratory and imaging with result approval, pharmacy dispensing, store and inventory with batches and expiry, billing and payments, HMO and NHIS claims, double-entry accounting, HR and payroll, mortuary, audit, and DHIS2 / NHMIS reporting.'],
            ['q' => 'Is CoreHealth cloud-based or on-premise?', 'a' => 'Both. CorestreamNG can host a facility\'s installation on its own web address, or install CoreHealth on the hospital\'s own server so it keeps running on the hospital network.'],
            ['q' => 'Does CoreHealth have mobile apps?', 'a' => 'Yes. A staff app for phones, tablets and desktops mirrors every web workspace with the same role permissions, and a patient app gives patients their own records.'],
            ['q' => 'Does CoreHealth handle HMO, NHIS and insurance billing?', 'a' => 'Yes. CoreHealth keeps HMO schemes and tariffs, checks coverage when services are ordered, splits what the patient and the HMO pay, and tracks claims and remittances.'],
            ['q' => 'Does CoreHealth include accounting?', 'a' => 'Yes. Payments, bills, stock movements and expenses post double-entry journals automatically, with a general ledger, financial statements and audit trail.'],
            ['q' => 'Does CoreHealth work with DHIS2 and NHMIS?', 'a' => 'Yes. CoreHealth produces the NHMIS monthly summary from patient records, with a drill-down to the records behind every figure, and can submit data to DHIS2.'],
            ['q' => 'Is the AI making clinical decisions?', 'a' => 'No. The AI clinical scribe drafts transcripts, notes and summaries to save time. Clinicians review, edit and approve everything before it becomes part of the record.'],
            ['q' => 'Is CoreHealth interoperable with other systems?', 'a' => 'Yes. CoreHealth offers REST APIs with HL7 FHIR R4, openEHR and OpenEMR-compatible endpoints, uses LOINC, UCUM, WHO ATC and ICD-10, and ships JavaScript and Python SDKs.'],
            ['q' => 'How does CoreHealth protect patient data?', 'a' => 'Role-based access, a full audit trail of record views and changes, consent capture for sensitive data and pseudonymisation before any external handoff, in line with the Nigeria Data Protection Act (NDPA) 2023.'],
            ['q' => 'Does CoreHealth support telemedicine?', 'a' => 'Yes, through WeCare247 video consultations linked to the same patient record.'],
            ['q' => 'How long does a typical implementation take?', 'a' => 'Most facilities go live within 2 to 4 weeks. CorestreamNG configures departments and services, imports existing records and trains each team by role.'],
            ['q' => 'How much does CoreHealth cost?', 'a' => 'Pricing depends on the size of the facility and whether it is hosted or on-premise. Contact CorestreamNG for a quote at ' . $vendor['contact_url'] . '.'],
            ['q' => 'Do you offer training and support?', 'a' => 'Yes. Role-based onboarding is part of every rollout, with ongoing support and regular updates from the CorestreamNG team.'],
        ];
    }

    /**
     * Questions answered from this facility's own data (shown first on the branded page and in its FAQPage schema).
     *
     * @return array<int, array{q: string, a: string}>
     */
    public function facilityFaq(): array
    {
        $name = $this->facilityName();
        $address = $this->facilityAddress();
        $phones = $this->facilityPhones();
        $emails = $this->facilityEmails();
        $faq = [];

        if ($address) {
            $faq[] = ['q' => 'Where is ' . $name . ' located?', 'a' => $name . ' is at ' . $address . '.'];
        }

        $contacts = [];
        if ($phones) {
            $contacts[] = 'call ' . $this->humanList($phones, 'or');
        }
        if ($emails) {
            $contacts[] = 'email ' . $this->humanList($emails, 'or');
        }
        if ($contacts) {
            $faq[] = ['q' => 'How do I contact ' . $name . '?', 'a' => ucfirst(implode(', or ', $contacts)) . '.'];
        }

        if ($phones || $address) {
            $faq[] = [
                'q' => 'How do I book a consultation or test at ' . $name . '?',
                'a' => trim(($phones ? 'Call ' . $phones[0] : '') . ($phones && $address ? ' or visit' : ($address ? 'Visit' : ''))
                    . ($address ? ' the reception at ' . $address : '')) . '. Bring a referral if you have one.',
            ];
        }

        $questions = [
            'Consultations and specialist clinics' => 'Which specialist clinics and consultations does %s offer?',
            'Laboratory tests' => 'Which laboratory tests can I do at %s?',
            'Imaging and radiology' => 'Which scans and imaging services does %s offer?',
            'Procedures' => 'Which procedures are done at %s?',
        ];
        foreach ($this->facilityServices() as $group => $names) {
            $sample = array_slice($names, 0, 12);
            $more = count($names) > count($sample) ? ', and ' . (count($names) - count($sample)) . ' more' : '';
            $faq[] = [
                'q' => sprintf($questions[$group] ?? ('Which ' . Str::lower($group) . ' does %s offer?'), $name),
                'a' => implode(', ', $sample) . $more . '.',
            ];
        }

        $hmos = $this->facilityHmos();
        if ($hmos) {
            $sample = array_slice($hmos, 0, 25);
            $more = count($hmos) > count($sample) ? ', and ' . (count($hmos) - count($sample)) . ' more' : '';
            $faq[] = [
                'q' => 'Which HMOs and health insurance schemes does ' . $name . ' accept?',
                'a' => $name . ' works with ' . implode(', ', $sample) . $more . '. Bring your HMO card; private (self-paying) patients are also welcome.',
            ];
        }

        $faq[] = [
            'q' => 'How do I get my test results from ' . $name . '?',
            'a' => 'Results are checked and approved in ' . $name . '\'s electronic records, then reviewed with you by your doctor. Ask at reception for a printed copy.',
        ];
        $faq[] = [
            'q' => 'Does ' . $name . ' keep electronic medical records?',
            'a' => 'Yes. ' . $name . ' runs ' . config('seo.product.full_name') . ', a hospital management and electronic medical records system, so your history, results and prescriptions are available to your care team.',
        ];

        return $faq;
    }

    /**
     * Active HMOs and insurance schemes the facility works with (Self/Private excluded), from the HMO list.
     *
     * @return string[]
     */
    public function facilityHmos(): array
    {
        $key = 'seo_facility_hmos_' . md5((string) DB::connection()->getDatabaseName());

        return Cache::remember($key, 3600, function () {
            try {
                return \App\Models\Hmo::query()
                    ->where('status', 1)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                    ->reject(fn ($hmo) => \App\Helpers\HmoHelper::isPrivateHmo($hmo->id)
                        || preg_match('/\b(private|self|walk[- ]?in|cash|test|dummy|staff)\b/i', (string) $hmo->name))
                    ->map(fn ($hmo) => trim((string) $hmo->name))
                    ->filter()
                    ->unique(fn ($n) => Str::lower($n))
                    ->values()
                    ->all();
            } catch (\Throwable $e) {
                return [];
            }
        });
    }

    // ------------------------------------------------------------------ structured data (JSON-LD)

    public function productJsonLd(): array
    {
        $vendor = config('seo.vendor');
        $product = config('seo.product');
        $base = $this->productUrl();
        $orgId = $vendor['url'] . '/#organization';

        $facilities = collect(config('seo.facilities', []))->map(function (array $f) {
            return array_filter([
                '@type' => $f['type'] ?? 'Hospital',
                'name' => $f['name'],
                'url' => $f['website'] ?? $f['url'] ?? null,
                'address' => $f['city'] ? array_filter([
                    '@type' => 'PostalAddress',
                    'streetAddress' => $f['address'] ?? null,
                    'addressLocality' => $f['city'],
                    'addressRegion' => $f['region'] ?? null,
                    'addressCountry' => 'NG',
                ]) : null,
            ]);
        })->values()->all();

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                [
                    '@type' => 'Organization',
                    '@id' => $orgId,
                    'name' => $vendor['name'],
                    'alternateName' => [$vendor['brand'], 'Corestream'],
                    'url' => $vendor['url'],
                    'email' => $vendor['email'],
                    'telephone' => $vendor['phone'],
                    'address' => [
                        '@type' => 'PostalAddress',
                        'addressLocality' => $vendor['city'],
                        'addressRegion' => $vendor['region'],
                        'addressCountry' => $vendor['country'],
                    ],
                    'sameAs' => $vendor['same_as'],
                ],
                $this->productBrand(),
                [
                    '@type' => 'WebSite',
                    '@id' => $base . '/#website',
                    'url' => $base . '/',
                    'name' => $product['full_name'],
                    'image' => $this->productLogoUrl(),
                    'publisher' => ['@id' => $orgId],
                    'inLanguage' => 'en',
                ],
                [
                    '@type' => 'SoftwareApplication',
                    '@id' => $base . '/#software',
                    'name' => $product['name'],
                    'alternateName' => [$product['full_name'], 'CoreHealth EMR', 'CoreHealth HMIS'],
                    'image' => $this->productLogoUrl(),
                    'logo' => $this->productLogoUrl(),
                    'brand' => ['@id' => $this->productUrl() . '/#brand'],
                    'screenshot' => $this->productScreenshotUrl(),
                    'description' => $product['description'],
                    'url' => $base . '/',
                    'applicationCategory' => 'HealthApplication',
                    'applicationSubCategory' => 'Electronic Medical Records (EMR) and Hospital Management System (HMIS)',
                    'operatingSystem' => 'Web browser, Android, iOS, Windows, macOS, Linux',
                    'softwareVersion' => (string) config('app.version', '2.6'),
                    'featureList' => array_map(fn ($m) => $m['name'] . ': ' . $m['summary'], $this->productModules()),
                    'author' => ['@id' => $orgId],
                    'publisher' => ['@id' => $orgId],
                    'areaServed' => ['@type' => 'Country', 'name' => 'Nigeria'],
                    'softwareHelp' => ['@type' => 'CreativeWork', 'url' => $base . $product['docs_path']],
                    'offers' => [
                        '@type' => 'Offer',
                        'url' => $vendor['contact_url'],
                        'availability' => 'https://schema.org/InStock',
                        'seller' => ['@id' => $orgId],
                    ],
                    'subjectOf' => array_map(fn ($m) => ['@type' => 'WebPage', 'name' => 'CoreHealth ' . $m['name'], 'url' => $base . $m['doc']], $this->productModules()),
                ],
                [
                    '@type' => 'ItemList',
                    'name' => 'Healthcare facilities running CoreHealth',
                    'itemListElement' => array_map(
                        fn ($facility, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'item' => $facility],
                        $facilities,
                        array_keys($facilities)
                    ),
                ],
                $this->faqPage($this->productFaq()),
            ],
        ];
    }

    public function facilityJsonLd(): array
    {
        $root = $this->root();
        $name = $this->facilityName();
        $vendor = config('seo.vendor');
        $site = $this->facilityWebsite();

        $facility = array_filter([
            '@type' => ['MedicalOrganization', $this->facilityType()],
            '@id' => ($site ?: $root) . '/#facility',
            'name' => $name,
            'url' => ($site ?: $root) . '/',
            'logo' => $this->logoUrl(),
            'image' => $this->logoUrl(),
            'description' => $this->facilityDescription(),
            'telephone' => $this->facilityPhones()[0] ?? null,
            'email' => $this->facilityEmails()[0] ?? null,
            'address' => $this->facilityAddress() ? array_filter([
                '@type' => 'PostalAddress',
                'streetAddress' => $this->facilityAddress(),
                'addressLocality' => $this->facilityCity(),
                'addressCountry' => 'NG',
            ]) : null,
            'sameAs' => array_values(array_filter([$site ? $root . '/' : null])),
            'availableService' => collect($this->facilityServices())->flatMap(
                fn ($names, $group) => collect($names)->take(40)->map(fn ($n) => [
                    '@type' => str_contains($group, 'Laboratory') || str_contains($group, 'Imaging') ? 'MedicalTest' : (str_contains($group, 'Procedures') ? 'MedicalProcedure' : 'MedicalTherapy'),
                    'name' => $n,
                ])
            )->values()->all(),
        ]);

        return [
            '@context' => 'https://schema.org',
            '@graph' => [
                $facility,
                [
                    '@type' => 'WebSite',
                    '@id' => $root . '/#website',
                    'url' => $root . '/',
                    'name' => $name,
                    'publisher' => ['@id' => ($site ?: $root) . '/#facility'],
                    'inLanguage' => 'en',
                ],
                [
                    '@type' => 'SoftwareApplication',
                    'name' => 'CoreHealth',
                    'alternateName' => config('seo.product.full_name'),
                    'image' => $this->productLogoUrl(),
                    'brand' => $this->productBrand(),
                    'url' => $this->productUrl() . '/',
                    'applicationCategory' => 'HealthApplication',
                    'author' => ['@type' => 'Organization', 'name' => $vendor['name'], 'url' => $vendor['url']],
                ],
                $this->faqPage($this->facilityFaq()),
            ],
        ];
    }

    /** The CoreHealth EMR brand and its official logo (one node, shared by both kinds of page). */
    public function productBrand(): array
    {
        return [
            '@type' => 'Brand',
            '@id' => $this->productUrl() . '/#brand',
            'name' => 'CoreHealth EMR',
            'alternateName' => [config('seo.product.full_name'), 'CoreHealth'],
            'logo' => [
                '@type' => 'ImageObject',
                'url' => $this->productLogoUrl(),
                'width' => 512,
                'height' => 512,
                'caption' => config('seo.product.full_name') . ' logo',
            ],
            'url' => $this->productUrl() . '/',
        ];
    }

    public function facilityType(): string
    {
        $configured = collect(config('seo.facilities', []))->first(fn ($f) => Str::lower($f['name']) === Str::lower($this->facilityName()));
        if ($configured) {
            return $configured['type'];
        }

        $groups = array_keys($this->facilityServices());
        $diagnosticOnly = $groups && !array_diff($groups, ['Laboratory tests', 'Imaging and radiology']);

        return $diagnosticOnly ? 'DiagnosticLab' : (preg_match('/clinic/i', $this->facilityName()) ? 'MedicalClinic' : 'Hospital');
    }

    /**
     * Product modules, each with the user guide that documents it (single list for the page, JSON-LD and llms.txt).
     *
     * @return array<int, array{name: string, summary: string, doc: string}>
     */
    public function productModules(): array
    {
        $g = '/docs/user-guides/workbenches/';

        return [
            ['name' => 'Reception and health records', 'summary' => 'patient registration, search, queues and visit history', 'doc' => $g . 'reception'],
            ['name' => 'Doctor\'s workbench', 'summary' => 'consultations, diagnoses (ICD-10), prescriptions, lab and imaging orders, admissions', 'doc' => $g . 'doctor'],
            ['name' => 'AI clinical scribe', 'summary' => 'voice dictation, transcripts and draft notes the clinician approves', 'doc' => $g . 'doctor/clinical-ai-scribe'],
            ['name' => 'Nursing', 'summary' => 'vital signs, charts, medication administration and ward care', 'doc' => $g . 'nursing'],
            ['name' => 'Inpatient and beds', 'summary' => 'admissions, transfers, bed management and discharge', 'doc' => $g . 'inpatient'],
            ['name' => 'Maternity', 'summary' => 'antenatal care, labour, delivery, postnatal and child health', 'doc' => $g . 'maternity'],
            ['name' => 'Theatre and surgery', 'summary' => 'surgical bookings, checklists and operation notes', 'doc' => $g . 'theatre'],
            ['name' => 'Laboratory (LIS)', 'summary' => 'specimens, result entry with shared templates, approval and printing', 'doc' => $g . 'laboratory'],
            ['name' => 'Imaging and radiology', 'summary' => 'imaging requests, reports and approval', 'doc' => $g . 'imaging'],
            ['name' => 'Pharmacy', 'summary' => 'prescription queue, packs, dispensing and returns', 'doc' => $g . 'pharmacy'],
            ['name' => 'Store and inventory', 'summary' => 'batches, expiry, FIFO stock, purchase orders and requisitions', 'doc' => $g . 'inventory'],
            ['name' => 'Billing and payments', 'summary' => 'bills, deposits, receipts and cashier reconciliation', 'doc' => $g . 'billing'],
            ['name' => 'HMO and NHIS', 'summary' => 'schemes, tariffs, coverage checks, claims and remittances', 'doc' => $g . 'hmo'],
            ['name' => 'Accounting', 'summary' => 'automatic double-entry journals, ledgers and financial statements', 'doc' => $g . 'accounting'],
            ['name' => 'HR and payroll', 'summary' => 'staff records, leave, payroll and self-service', 'doc' => $g . 'hr'],
            ['name' => 'Mortuary', 'summary' => 'admissions, storage and release', 'doc' => $g . 'mortuary'],
            ['name' => 'NHMIS and DHIS2 reporting', 'summary' => 'monthly NHMIS summary from records, with drill-down evidence', 'doc' => $g . 'nhmis'],
            ['name' => 'Telemedicine (WeCare247)', 'summary' => 'video consultations linked to the patient record', 'doc' => $g . 'wecare'],
            ['name' => 'Staff and patient mobile apps', 'summary' => 'every workspace on phone, tablet and desktop; patients\' own records', 'doc' => '/docs/user-guides/native-client'],
            ['name' => 'Interoperability', 'summary' => 'HL7 FHIR R4, openEHR and OpenEMR APIs with JavaScript and Python SDKs', 'doc' => '/docs/developer/interoperability/rest-api-crud-endpoints'],
        ];
    }

    // ------------------------------------------------------------------ helpers

    protected function faqPage(array $faq): array
    {
        return [
            '@type' => 'FAQPage',
            'mainEntity' => array_map(fn ($item) => [
                '@type' => 'Question',
                'name' => $item['q'],
                'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['a']],
            ], $faq),
        ];
    }

    /**
     * A service name as the public would search for it: no ward/price variants, weekdays, staff types or
     * doctors' names. Returns '' for billing items that are not a service (registration, sheets, staff schemes).
     */
    public function cleanServiceName(string $name): string
    {
        $name = trim(preg_replace('/\s+/', ' ', $name) ?? $name);
        if ($name === '' || preg_match('/^follow[- ]?up\b/i', $name) || preg_match('/\b(staff|sheet|folder|registration|retainer|ward round|on[- ]?call|review|card|deposit|dummy|test service|cbn|idl|tcn)\b/i', $name)) {
            return '';
        }

        $days = 'monday|tuesday|wednesday|thursday|friday|saturday|sunday|weekend|weekday';
        $variants = $days . '|free|night|nurses?|doctor|nhis|hmos?|private|general ward|minor|major|booked|unbooked|paediatric|adult|first visit\S*|follow[- ]?up( visit)?|new|old';

        $name = preg_replace('/^(private ward|icu|amenity ward|general ward)\s*-\s*/i', '', $name) ?? $name;
        $name = preg_replace('/\s+by\s+dr\.?\s+\S+.*$/i', '', $name) ?? $name;                       // "… by Dr X - First visit"
        $name = preg_replace('/\s*\((?:' . $variants . ')\)/i', '', $name) ?? $name;                // "(Booked)", "(Nurse)"
        $name = preg_replace('/\s*-?\s*\b(?:' . $days . ')\b\s*-?/i', ' ', $name) ?? $name;         // weekdays anywhere
        do {                                                                                         // trailing "- Free", "- Nurse", " Night"…
            $before = $name;
            $name = preg_replace('/\s*-\s*(?:' . $variants . ')\s*$/i', '', $name) ?? $name;
            $name = preg_replace('/\s+(?:night|nurses?|doctor|free)\s*$/i', '', $name) ?? $name;
        } while ($name !== $before);

        $name = trim(preg_replace('/\s{2,}/', ' ', preg_replace('/\s*-\s*-\s*/', ' - ', $name) ?? $name) ?? $name, " -");
        if ($name !== '' && strlen($name) > 10 && mb_strtoupper($name) === $name) {
            $name = ucwords(mb_strtolower($name));
        }

        return mb_strlen($name) >= 3 ? $name : '';
    }

    /** @return string[] */
    protected function splitList(?string $value): array
    {
        return array_values(array_filter(array_map('trim', preg_split('/[,;\/|]+/', (string) $value) ?: [])));
    }

    protected function humanList(array $items, string $last = 'and'): string
    {
        $items = array_values(array_filter($items));
        if (count($items) <= 1) {
            return (string) ($items[0] ?? '');
        }

        return implode(', ', array_slice($items, 0, -1)) . ' ' . $last . ' ' . end($items);
    }
}
