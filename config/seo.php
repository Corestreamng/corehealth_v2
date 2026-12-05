<?php

/*
|--------------------------------------------------------------------------
| Search engines and AI assistants
|--------------------------------------------------------------------------
|
| Every CoreHealth install serves its own robots.txt, sitemap.xml, llms.txt and
| structured data from these settings plus Hospital Config (name, logo,
| address, phones, description, service catalogue).
|
| - The product site (CoreHealth EMR by CorestreamNG) is the install that shows the
|   non-branded welcome page; its canonical home is `product_url`.
| - Facility installs show the branded page and describe the facility.
| - `facilities` is the public "Running on CoreHealth" list shown on the product
|   site and in its llms.txt. Add a facility here when it goes live.
|
| Docs: docs/developer/public-pages.md
*/

return [
    // Per-install settings (indexing switch, the facility's own website, Search Console and Bing
    // verification codes) live in Hospital Config and are read with appsettings(): see SeoService.

    // The public CoreHealth product site and live demo (the same on every install).
    'product_url' => 'https://corehealth.corestream.ng',

    'product' => [
        'name' => 'CoreHealth',
        'full_name' => 'CoreHealth EMR by CorestreamNG',
        'tagline' => 'The AI-powered hospital management system (EMR / HMIS) for Africa',
        'description' => 'CoreHealth EMR is a complete hospital management and electronic medical records system (EMR / HMIS) built by '
            . 'Corestream Networks and Robotics Limited (CorestreamNG) in Jos, Nigeria. One platform runs reception and patient records, '
            . 'doctors\' consultations with an AI clinical scribe, nursing, maternity, theatre, laboratory, imaging, pharmacy, store and '
            . 'inventory, billing, HMO and NHIS claims, double-entry accounting, HR and payroll, and DHIS2 / NHMIS reporting, with staff '
            . 'and patient mobile apps and HL7 FHIR interoperability.',
        'docs_path' => '/docs/',
        // Must match `description` in docs/.vitepress/config.mjs (pages without their own description use it).
        'docs_description' => 'How to use CoreHealth EMR by CorestreamNG, the hospital management system and EMR: step-by-step guides for every department and the developer API reference.',
    ],

    'vendor' => [
        'name' => 'Corestream Networks and Robotics Limited',
        'brand' => 'CorestreamNG',
        'url' => 'https://corestream.ng',
        'contact_url' => 'https://corestream.ng/public/contact',
        'email' => 'hello@corestream.ng',
        'phone' => '+2348160876560',
        'phone_display' => '+234 (0) 816 087 6560',
        'city' => 'Jos',
        'region' => 'Plateau State',
        'country' => 'NG',
        'same_as' => [
            'https://www.linkedin.com/company/corestreamng',
            'https://x.com/corestreamng',
            'https://www.instagram.com/corestreamng',
            'https://www.facebook.com/Thecorestream',
        ],
    ],

    /*
     * Facilities running CoreHealth. `url` is the public CoreHealth install (null when it runs only on the
     * hospital's own network); `website` is the facility's own site, if any. `type` is a schema.org type.
     */
    'facilities' => [
        [
            'name' => 'Our Lady of Apostles Hospital, Jos',
            'short' => 'OLA Hospital Jos',
            'type' => 'Hospital',
            'city' => 'Jos',
            'region' => 'Plateau State',
            'address' => '1 Zaria Bye-pass, Jos North, Plateau State',
            'deployment' => 'On-premise, on the hospital\'s own server',
            'url' => null,
            'website' => null,
        ],
        [
            'name' => 'Skane Radiodiagnostic Medical Foundation',
            'short' => 'Skane Radiodiagnostic',
            'type' => 'DiagnosticLab',
            'city' => 'Jos',
            'region' => 'Plateau State',
            'address' => '32b D. B. Zang Road, opposite Plateau State Specialist Hospital, Jos',
            'deployment' => 'Hosted by CorestreamNG',
            'url' => 'https://skane.corestream.ng',
            'website' => null,
        ],
        [
            'name' => 'DRG Hospital Ltd',
            'short' => 'DRG Hospital',
            'type' => 'Hospital',
            'city' => null,
            'region' => null,
            'address' => null,
            'deployment' => 'Hosted by CorestreamNG',
            'url' => 'https://drg-emr.corestream.ng',
            'website' => null,
        ],
        [
            'name' => 'Hopehill Specialist Medical Center',
            'short' => 'Hopehill Medical Center',
            'type' => 'Hospital',
            'city' => 'Jos',
            'region' => 'Plateau State',
            'address' => '7C Hospital Place, GRA, Jos, Plateau State',
            'deployment' => 'Hosted beside the hospital\'s website',
            'url' => 'https://hopehillmedicals.com.ng/emr',
            'website' => 'https://hopehillmedicals.com.ng',
        ],
    ],
];
