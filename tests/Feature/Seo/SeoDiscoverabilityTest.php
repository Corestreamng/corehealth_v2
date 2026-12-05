<?php

namespace Tests\Feature\Seo;

use App\Models\ApplicationStatu;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

/**
 * robots.txt, sitemap.xml, llms.txt, the welcome page's meta tags and JSON-LD, and the
 * noindex header, for the product site (corehealth.corestream.ng) and for a facility install.
 */
class SeoDiscoverabilityTest extends TestCase
{
    protected const PRODUCT = 'https://corehealth.corestream.ng';
    protected const FACILITY = 'https://facility-test.example.ng';

    protected function install(string $root, bool $branded, array $extra = []): void
    {
        $settings = ApplicationStatu::first();
        $settings->forceFill(array_merge([
            'show_branded_homepage' => $branded,
            'seo_indexable' => true,
            'seo_facility_website' => null,
            'seo_google_verification' => null,
            'seo_bing_verification' => null,
        ], $extra))->save();
        Cache::forget('app_settings');
        appsettings(null, true);
        Cache::flush();
        URL::forceRootUrl($root);
        URL::forceScheme('https');
    }

    protected function jsonLd(string $html): array
    {
        $this->assertMatchesRegularExpression('#<script type="application/ld\+json">(.*?)</script>#s', $html);
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        $data = json_decode($m[1], true);
        $this->assertIsArray($data, 'JSON-LD must be valid JSON');

        return collect($data['@graph'])->keyBy(fn ($n) => is_array($n['@type']) ? $n['@type'][0] : $n['@type'])->all();
    }

    public function test_product_site_is_indexable_and_describes_corehealth(): void
    {
        $this->install(self::PRODUCT, false, ['seo_google_verification' => '<meta name="google-site-verification" content="abc123" />']);

        $html = $this->get('/')->assertOk()->assertHeaderMissing('X-Robots-Tag')->getContent();

        $this->assertStringContainsString('<meta name="robots" content="index, follow', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://corehealth.corestream.ng/" />', $html);
        $this->assertStringContainsString('<meta name="google-site-verification" content="abc123" />', $html);
        $this->assertStringContainsString('<title>CoreHealth EMR by CorestreamNG', $html);
        $this->assertStringContainsString('images/brand/corehealth-emr-lockup.png', $html, 'Official logo on the product page');
        // Contact details on the product page are CorestreamNG's (config/seo.php), not the install's Hospital Config.
        $this->assertStringContainsString(config('seo.vendor.email'), $html);
        $this->assertStringContainsString(config('seo.vendor.phone_display'), $html);
        $this->assertStringContainsString('How do I contact CorestreamNG about CoreHealth?', $html);

        $graph = $this->jsonLd($html);
        $this->assertSame('CoreHealth', $graph['SoftwareApplication']['name']);
        $this->assertContains('CoreHealth EMR by CorestreamNG', $graph['SoftwareApplication']['alternateName']);
        $this->assertSame('https://corehealth.corestream.ng/images/brand/corehealth-emr-logo-512.png', $graph['SoftwareApplication']['image']);
        $this->assertSame('CoreHealth EMR', $graph['Brand']['name']);
        $this->assertSame('https://corehealth.corestream.ng/images/brand/corehealth-emr-logo-512.png', $graph['Brand']['logo']['url']);
        $this->assertStringContainsString('<meta property="og:image" content="https://corehealth.corestream.ng/images/corehealth-og.png" />', $html);
        foreach (['images/brand/corehealth-emr-logo-512.png', 'images/brand/corehealth-emr-lockup.png', 'images/corehealth-og.png'] as $file) {
            $this->assertFileExists(public_path($file));
        }
        $this->assertSame('Corestream Networks and Robotics Limited', $graph['Organization']['name']);
        $this->assertCount(count(config('seo.facilities')), $graph['ItemList']['itemListElement']);

        // Every FAQ answer in the structured data is visible on the page (search engine requirement).
        foreach ($graph['FAQPage']['mainEntity'] as $question) {
            $this->assertStringContainsString(e($question['name']), $html);
        }
        // Every facility and every module guide is linked from the page.
        foreach (config('seo.facilities') as $facility) {
            $this->assertStringContainsString(e($facility['name']), $html);
        }
        $this->assertStringContainsString('https://corehealth.corestream.ng/docs/user-guides/workbenches/pharmacy', $html);

        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringContainsString('Allow: /', $robots);
        $this->assertStringNotContainsString("Disallow: /docs/\n", $robots, 'The product site lets search engines read the docs');
        $this->assertStringContainsString('Disallow: /docs/images/', $robots);
        $this->assertStringContainsString('Sitemap: https://corehealth.corestream.ng/sitemap.xml', $robots);

        $sitemap = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('<loc>https://corehealth.corestream.ng/</loc>', $sitemap);
        if (is_file(public_path('docs/user-guides/workbenches/pharmacy.html'))) {
            $this->assertStringContainsString('<loc>https://corehealth.corestream.ng/docs/user-guides/workbenches/pharmacy</loc>', $sitemap);
            $this->assertStringNotContainsString('.html</loc>', $sitemap);
        }

        $llms = $this->get('/llms.txt')->assertOk()->getContent();
        $this->assertStringStartsWith('# CoreHealth EMR by CorestreamNG', $llms);
        $this->assertStringContainsString(config('seo.vendor.email'), $llms);
        $this->assertStringContainsString('https://skane.corestream.ng', $llms);
        $this->assertStringContainsString('### Which hospitals use CoreHealth?', $llms);

        if (is_dir(base_path('docs/user-guides'))) {
            $full = $this->get('/llms-full.txt')->assertOk()->getContent();
            $this->assertStringContainsString('Page: https://corehealth.corestream.ng/docs/user-guides/workbenches/pharmacy', $full);
            $this->assertStringNotContainsString('](/images/', $full, 'Screenshots are left out');
        }
    }

    public function test_facility_install_describes_the_facility_and_leaves_docs_to_the_product_site(): void
    {
        $this->install(self::FACILITY, true, [
            'site_name' => 'Zz Test Specialist Hospital',
            'contact_address' => '7 Test Road, Jos, Plateau State',
            'contact_phones' => '+2348000000001, +2348000000002',
            'contact_emails' => null,
            'seo_facility_website' => 'https://www.zz-test-hospital.ng/',
        ]);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<meta name="robots" content="index, follow', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://facility-test.example.ng/" />', $html);
        $this->assertStringContainsString('<title>Zz Test Specialist Hospital, Jos', $html);
        $this->assertStringContainsString('href="https://corehealth.corestream.ng/"', $html, 'Links back to CoreHealth');
        $this->assertStringContainsString('class="powered-by-corehealth"', $html, 'Facility footer carries the CoreHealth EMR logo');

        $graph = $this->jsonLd($html);
        $this->assertSame('Zz Test Specialist Hospital', $graph['MedicalOrganization']['name']);
        $this->assertSame('https://www.zz-test-hospital.ng/', $graph['MedicalOrganization']['url'], 'The facility website is its main page');
        $this->assertSame('+2348000000001', $graph['MedicalOrganization']['telephone']);
        $this->assertSame('Jos', $graph['MedicalOrganization']['address']['addressLocality']);
        $this->assertStringContainsString('href="tel:+2348000000001"', $html, 'Call links use the first number');
        $this->assertStringContainsString('Where is Zz Test Specialist Hospital located?', $html);
        $this->assertStringContainsString('How do I book a consultation or test at Zz Test Specialist Hospital?', $html);

        // Branded page: only the facility's own details, never CorestreamNG's, and no invented answers.
        $this->assertStringNotContainsString(config('seo.vendor.email'), $html, 'No email set: none shown');
        $this->assertStringNotContainsString(config('seo.vendor.phone_display'), $html);
        $this->assertStringNotContainsString('visiting hours', strtolower($html));
        $faq = collect($graph['FAQPage']['mainEntity'])->pluck('name')->all();
        $visible = collect(app(\App\Services\Seo\SeoService::class)->facilityFaq())->pluck('q')->all();
        $this->assertSame($visible, $faq, 'The FAQ shown and the FAQ in structured data are the same list');
        $hmos = app(\App\Services\Seo\SeoService::class)->facilityHmos();
        if ($hmos) {
            $this->assertContains('Which HMOs and health insurance schemes does Zz Test Specialist Hospital accept?', $faq);
            $this->assertNotContains('Private', $hmos);
        }

        $robots = $this->get('/robots.txt')->assertOk()->getContent();
        $this->assertStringContainsString("Disallow: /docs/\n", $robots);
        $this->assertStringContainsString('Sitemap: https://facility-test.example.ng/sitemap.xml', $robots);

        $sitemap = $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString('<loc>https://facility-test.example.ng/</loc>', $sitemap);
        $this->assertStringNotContainsString('/docs/', $sitemap);

        $llms = $this->get('/llms.txt')->assertOk()->getContent();
        $this->assertStringStartsWith('# Zz Test Specialist Hospital', $llms);
        $this->assertStringContainsString('CoreHealth EMR by CorestreamNG', $llms);

        // Docs copies on a facility are not indexed (their canonical is the product site).
        if (is_file(public_path('docs/index.html'))) {
            $this->get('/docs/')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
    }

    public function test_previews_and_copies_of_the_product_page_are_not_indexed(): void
    {
        $this->install(self::FACILITY, true);

        $html = $this->get('/?branded=0')->assertOk()->getContent();
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow" />', $html);
        $this->assertStringContainsString('<link rel="canonical" href="https://corehealth.corestream.ng/" />', $html);

        $this->install(self::FACILITY, false);
        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('<meta name="robots" content="noindex, follow" />', $html, 'Only the product host indexes the product page');
    }

    public function test_switching_indexing_off_hides_the_whole_install(): void
    {
        $this->install(self::FACILITY, true, ['seo_indexable' => false]);

        $this->assertStringContainsString("Disallow: /\n", $this->get('/robots.txt')->getContent());
        $this->assertStringContainsString('noindex', $this->get('/')->getContent());
        $this->assertStringNotContainsString('<url>', $this->get('/sitemap.xml')->getContent());
        $this->get('/llms.txt')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_staff_and_api_pages_are_never_indexed(): void
    {
        $this->install(self::PRODUCT, false);

        $this->get('/login')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/csrf-token')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->getJson('/api/mobile/staff/workspaces')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        if (is_file(public_path('docs/index.html'))) {
            $this->get('/docs/')->assertOk()->assertHeaderMissing('X-Robots-Tag');
        }
    }

    public function test_docs_route_refuses_paths_outside_the_docs_and_404s_unknown_pages(): void
    {
        $this->get('/docs/..%2F..%2F.env')->assertNotFound();
        $this->get('/docs/user-guides/../../../.env')->assertNotFound();
        if (is_file(public_path('docs/index.html'))) {
            $this->get('/docs/no-such-page-' . uniqid())->assertNotFound();
            $this->get('/docs/user-guides/workbenches/pharmacy')->assertOk();
        }
    }

    public function test_brand_logo_is_served_as_an_image(): void
    {
        $this->install(self::FACILITY, true);
        $settings = appsettings();

        $response = $this->get('/brand/logo');
        if (empty($settings->logo)) {
            $response->assertNotFound();
        } else {
            $response->assertOk();
            $this->assertStringStartsWith('image/', $response->headers->get('Content-Type'));
        }
        $this->get('/brand/anything-else')->assertNotFound();
    }
}
