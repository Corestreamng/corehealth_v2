<?php

namespace App\Http\Controllers;

use App\Services\Seo\SeoService;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;

/**
 * Public files search engines and AI assistants read: robots.txt, sitemap.xml, llms.txt,
 * and the facility logo and favicon as real images (structured data cannot use data: URIs).
 */
class SeoController extends Controller
{
    public function __construct(protected SeoService $seo)
    {
    }

    public function robots(): Response
    {
        $root = $this->seo->root();
        $lines = ['# ' . ($this->seo->isProductSite() ? config('seo.product.full_name') : $this->seo->facilityName() . ' (runs CoreHealth EMR by CorestreamNG)')];

        if (!$this->seo->indexable()) {
            $lines = array_merge($lines, ['User-agent: *', 'Disallow: /']);
        } else {
            $lines = array_merge($lines, [
                '# Search engines and AI assistants are welcome on the public pages.',
                '# Staff and patient areas answer with X-Robots-Tag: noindex.',
                'User-agent: *',
                'Allow: /',
                'Disallow: /api/',
                'Disallow: /storage/',
                'Disallow: /csrf-token',
                'Disallow: /metrics',
                // Documentation screenshots come from working systems: keep them out of image search.
                'Disallow: /docs/images/',
            ]);
            if (!$this->seo->isProductHost()) {
                // The documentation's home is the product site; facility copies are not indexed.
                $lines[] = 'Disallow: /docs/';
            }
            $lines[] = '';
            $lines[] = 'Sitemap: ' . $root . '/sitemap.xml';
        }

        return response(implode("\n", $lines) . "\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8'])
            ->setPublic()->setMaxAge(3600);
    }

    public function sitemap(): Response
    {
        $urls = [];
        if ($this->seo->indexable()) {
            $urls[] = ['loc' => $this->seo->root() . '/', 'lastmod' => now()->toDateString(), 'priority' => '1.0'];
            if ($this->seo->isProductHost()) {
                $urls = array_merge($urls, $this->docsUrls());
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>' . e($u['loc']) . '</loc><lastmod>' . $u['lastmod'] . '</lastmod><priority>' . $u['priority'] . "</priority></url>\n";
        }
        $xml .= "</urlset>\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8'])->setPublic()->setMaxAge(3600);
    }

    public function llms(): Response
    {
        $body = $this->seo->isProductSite() ? $this->productLlms() : $this->facilityLlms();

        return response($body, 200, ['Content-Type' => 'text/markdown; charset=UTF-8'])->setPublic()->setMaxAge(3600);
    }

    /**
     * The whole documentation as one Markdown file for AI assistants (product site only).
     * Facility installs answer with their own llms.txt.
     */
    public function llmsFull(): Response
    {
        if (!$this->seo->isProductSite()) {
            return $this->llms();
        }

        $base = $this->seo->productUrl() . '/docs/';
        $out = [rtrim($this->productLlms()), '', '# Documentation (full text)', ''];
        $out[] = 'Source: ' . $base . ' — the same pages as HTML. Screenshots are omitted.';

        foreach ($this->docsSources() as $rel => $file) {
            $md = (string) file_get_contents($file);
            $md = preg_replace('/^---\R.*?\R---\R/s', '', $md) ?? $md;                 // frontmatter
            $md = preg_replace('/!\[[^\]]*\]\([^)]*\)\R?/', '', $md) ?? $md;          // screenshots
            $md = preg_replace('/<span class="badge-role">(.*?)<\/span>/', '$1', $md) ?? $md;
            $md = preg_replace('/\R{3,}/', "\n\n", $md) ?? $md;
            $out[] = '';
            $out[] = '---';
            $out[] = '';
            $out[] = 'Page: ' . $base . $rel;
            $out[] = '';
            $out[] = trim($md);
        }

        return response(implode("\n", $out) . "\n", 200, ['Content-Type' => 'text/markdown; charset=UTF-8'])
            ->setPublic()->setMaxAge(3600);
    }

    public function brandImage(string $which): Response
    {
        $image = $this->seo->brandImage($which);
        abort_if($image === null, 404);

        return response($image['bytes'], 200, ['Content-Type' => $image['mime']])->setPublic()->setMaxAge(86400 * 7);
    }

    /** @return array<int, array{loc: string, lastmod: string, priority: string}> */
    protected function docsUrls(): array
    {
        $dir = public_path('docs');
        if (!is_dir($dir)) {
            return [];
        }

        $urls = [];
        $finder = (new Finder())->files()->in($dir)->name('*.html')->exclude(['assets', 'images', 'js'])->notName('404.html');
        foreach ($finder as $file) {
            $rel = str_replace('\\', '/', $file->getRelativePathname());
            $path = preg_replace('/(^|\/)index\.html$/', '$1', $rel);
            $path = preg_replace('/\.html$/', '', (string) $path);
            $depth = substr_count(trim((string) $path, '/'), '/');
            $urls[] = [
                'loc' => $this->seo->root() . '/docs/' . ltrim((string) $path, '/'),
                'lastmod' => date('Y-m-d', $file->getMTime()),
                'priority' => $path === '' ? '0.9' : (Str::startsWith((string) $path, 'releases/') ? '0.3' : ($depth <= 1 ? '0.8' : '0.6')),
            ];
        }
        usort($urls, fn ($a, $b) => strcmp($a['loc'], $b['loc']));

        return $urls;
    }

    /**
     * Built documentation pages with their titles and descriptions (from the HTML), user guides first, release notes last.
     *
     * @return array<int, array{title: string, url: string, description: string}>
     */
    protected function docsIndex(): array
    {
        $dir = public_path('docs');
        if (!is_dir($dir)) {
            return [];
        }

        $pages = [];
        $finder = (new Finder())->files()->in($dir)->name('*.html')->exclude(['assets', 'images', 'js'])->notName('404.html');
        foreach ($finder as $file) {
            $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 12000);
            preg_match('/<title>(.*?)<\/title>/s', $head, $t);
            preg_match('/<meta name="description" content="([^"]*)"/', $head, $d);
            $rel = preg_replace('/\.html$/', '', preg_replace('/(^|\/)index\.html$/', '$1', str_replace('\\', '/', $file->getRelativePathname())));
            $title = html_entity_decode(trim(preg_replace('/\s*\|.*$/', '', $t[1] ?? $rel)), ENT_QUOTES);
            $desc = html_entity_decode($d[1] ?? '', ENT_QUOTES);
            $pages[] = [
                'title' => $title !== '' ? $title : $rel,
                'url' => $this->seo->productUrl() . '/docs/' . $rel,
                'description' => $desc === config('seo.product.docs_description') ? '' : $desc,
                'order' => (Str::startsWith((string) $rel, 'releases/') ? '9' : (Str::startsWith((string) $rel, 'developer/') ? '5' : '1')) . $rel,
            ];
        }
        usort($pages, fn ($a, $b) => strcmp($a['order'], $b['order']));

        return array_map(fn ($p) => ['title' => $p['title'], 'url' => $p['url'], 'description' => $p['description']], $pages);
    }

    /**
     * Markdown sources of the docs (user guides, then developer pages), keyed by their docs path. Release notes excluded.
     *
     * @return array<string, string>
     */
    protected function docsSources(): array
    {
        $dir = base_path('docs');
        if (!is_dir($dir)) {
            return [];
        }

        $files = [];
        $finder = (new Finder())->files()->in($dir)->name('*.md')->exclude(['.vitepress', 'public', 'node_modules', 'releases'])->notName('walkthrough.md');
        foreach ($finder as $file) {
            $rel = str_replace('\\', '/', $file->getRelativePathname());
            $key = preg_replace('/\.md$/', '', preg_replace('/(^|\/)index\.md$/', '$1', $rel));
            $files[(string) $key] = $file->getRealPath();
        }
        uksort($files, function ($a, $b) {
            $rank = fn ($k) => ($k === '' ? '0' : (Str::startsWith($k, 'user-guides/') ? '1' : (Str::startsWith($k, 'developer/') ? '5' : '3'))) . $k;

            return strcmp($rank($a), $rank($b));
        });

        return $files;
    }

    protected function productLlms(): string
    {
        $base = $this->seo->productUrl();
        $vendor = config('seo.vendor');
        $out = ['# ' . config('seo.product.full_name'), '', '> ' . config('seo.product.description'), ''];

        $out[] = '- Live demo: ' . $base . '/';
        $out[] = '- Documentation (user guides and developer API): ' . $base . '/docs/';
        $out[] = '- Maker: ' . $vendor['name'] . ' (' . $vendor['brand'] . '), ' . $vendor['city'] . ', ' . $vendor['region'] . ', Nigeria: ' . $vendor['url'];
        $out[] = '- Contact and demo booking: ' . $vendor['contact_url'] . ' · ' . $vendor['email'];
        $out[] = '- Official logo: ' . $this->seo->productLogoUrl() . ' (share image: ' . $this->seo->productImageUrl() . ')';
        if (\App\Services\Demo\DemoMode::active()) {
            $out[] = '';
            $out[] = '## Try the live demo';
            $out[] = 'Sign in at ' . route('login') . ' with one tap per role, or type an email below with the password `' . \App\Services\Demo\DemoMode::password() . '` (also works in the CoreHealth staff app). Patient details are fictional or masked; the demo resets every midnight. JSON: ' . route('demo.accounts');
            foreach (\App\Services\Demo\DemoMode::accounts() as $a) {
                $out[] = '- ' . $a['label'] . ' (' . $a['role'] . '): `' . $a['email'] . '`: ' . $a['workspace'];
            }
        }
        $out[] = '';
        $out[] = '## Modules';
        foreach ($this->seo->productModules() as $m) {
            $out[] = '- [' . $m['name'] . '](' . $base . $m['doc'] . '): ' . $m['summary'];
        }
        $docs = $this->docsIndex();
        if ($docs) {
            $out[] = '';
            $out[] = '## Documentation pages';
            $out[] = 'Full text of every guide in one file: ' . $base . '/llms-full.txt';
            foreach ($docs as $d) {
                $out[] = '- [' . $d['title'] . '](' . $d['url'] . ')' . ($d['description'] ? ': ' . $d['description'] : '');
            }
        }
        $out[] = '';
        $out[] = '## Facilities running CoreHealth';
        foreach (config('seo.facilities', []) as $f) {
            $link = $f['website'] ?? $f['url'] ?? null;
            $out[] = '- ' . ($link ? '[' . $f['name'] . '](' . $link . ')' : $f['name'])
                . ($f['city'] && !Str::contains($f['name'], $f['city']) ? ', ' . $f['city'] : '')
                . ($f['region'] ? ', ' . $f['region'] : '')
                . ' (' . $f['deployment'] . ')'
                . (($f['url'] ?? null) && ($f['website'] ?? null) ? '; CoreHealth at ' . $f['url'] : '');
        }
        $out[] = '';
        $out[] = '## Questions and answers';
        foreach ($this->seo->productFaq() as $item) {
            $out[] = '';
            $out[] = '### ' . $item['q'];
            $out[] = $item['a'];
        }

        return implode("\n", $out) . "\n";
    }

    protected function facilityLlms(): string
    {
        $name = $this->seo->facilityName();
        $out = ['# ' . $name, '', '> ' . $this->seo->facilityDescription(), ''];

        if ($this->seo->facilityAddress()) {
            $out[] = '- Address: ' . $this->seo->facilityAddress();
        }
        if ($this->seo->facilityPhones()) {
            $out[] = '- Phone: ' . implode(', ', $this->seo->facilityPhones());
        }
        if ($this->seo->facilityEmails()) {
            $out[] = '- Email: ' . implode(', ', $this->seo->facilityEmails());
        }
        if ($this->seo->facilityWebsite()) {
            $out[] = '- Website: ' . $this->seo->facilityWebsite();
        }
        $out[] = '- Electronic medical records: CoreHealth EMR by CorestreamNG (' . $this->seo->productUrl() . '/)';
        $out[] = '';

        foreach ($this->seo->facilityServices() as $group => $names) {
            $out[] = '## ' . $group;
            foreach ($names as $n) {
                $out[] = '- ' . $n;
            }
            $out[] = '';
        }

        $out[] = '## Questions and answers';
        foreach ($this->seo->facilityFaq() as $item) {
            $out[] = '';
            $out[] = '### ' . $item['q'];
            $out[] = $item['a'];
        }

        return implode("\n", $out) . "\n";
    }
}
