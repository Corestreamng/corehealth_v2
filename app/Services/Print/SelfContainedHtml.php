<?php

namespace App\Services\Print;

/**
 * Makes a print page carry everything it needs, so a device can draw it without a session: stylesheets and
 * images served from this install's public folder are put inside the page. Files outside public/ are never read.
 */
class SelfContainedHtml
{
    public static function make(string $html): string
    {
        $html = preg_replace_callback('#<link\b[^>]*\brel=["\']stylesheet["\'][^>]*>#i', function ($m) {
            $href = self::attribute($m[0], 'href');
            $file = self::local($href);
            if ($file) {
                return "<style>\n" . self::styles($file) . "\n</style>";
            }

            return self::ours($href) ? '' : $m[0];
        }, $html);

        $html = preg_replace_callback('#<script\b[^>]*\bsrc=["\']([^"\']+)["\'][^>]*>\s*</script>#i', function ($m) {
            $file = self::local($m[1]);
            if ($file) {
                return '<script>' . str_replace('</script', '<\/script', file_get_contents($file)) . '</script>';
            }

            return self::ours($m[1]) ? '' : $m[0];
        }, $html);

        return preg_replace_callback('#(<img\b[^>]*\bsrc=)(["\'])([^"\']+)\2#i', function ($m) {
            $file = self::local($m[3]);
            if ($file) {
                return $m[1] . '"' . self::dataUri($file) . '"';
            }

            // A picture of this install that is not there shows nothing on the web either; ask for nothing
            return self::ours($m[3]) ? $m[1] . '"data:,"' : $m[0];
        }, $html);
    }

    private static function attribute(string $tag, string $name): string
    {
        return preg_match('#\b' . $name . '=["\']([^"\']+)["\']#i', $tag, $m) ? $m[1] : '';
    }

    private static function ours(string $url): bool
    {
        if (str_starts_with($url, 'data:')) {
            return false;
        }
        $host = parse_url($url, PHP_URL_HOST);

        return !$host || in_array($host, array_filter([request()->getHost(), parse_url((string) config('app.url'), PHP_URL_HOST)]), true);
    }

    /** The file behind a URL of this install, or null for anything else. */
    private static function local(string $url): ?string
    {
        if ($url === '' || str_starts_with($url, 'data:')) {
            return null;
        }
        $path = parse_url($url, PHP_URL_PATH) ?: '';
        $host = parse_url($url, PHP_URL_HOST);
        if ($host && !in_array($host, array_filter([request()->getHost(), parse_url((string) config('app.url'), PHP_URL_HOST)]), true)) {
            return null;
        }
        // An install may live in a sub-folder (usual on cPanel)
        $base = rtrim(request()->getBasePath(), '/');
        if ($base !== '' && str_starts_with($path, $base . '/')) {
            $path = substr($path, strlen($base));
        }
        $root = realpath(public_path());
        $storage = realpath(storage_path('app/public'));
        $file = realpath(public_path(ltrim(rawurldecode($path), '/')));
        if (!$file || !is_file($file) || filesize($file) > 3 * 1024 * 1024 || preg_match('/\.(php|phar|env)$/i', $file)) {
            return null;
        }

        // public/storage is a link to storage/app/public
        return str_starts_with($file, $root . DIRECTORY_SEPARATOR) || ($storage && str_starts_with($file, $storage . DIRECTORY_SEPARATOR)) ? $file : null;
    }

    private static function styles(string $file): string
    {
        return preg_replace_callback('#url\(\s*["\']?([^)"\']+)["\']?\s*\)#i', function ($m) use ($file) {
            if (str_starts_with($m[1], 'data:') || parse_url($m[1], PHP_URL_HOST)) {
                return $m[0];
            }
            $target = realpath(dirname($file) . '/' . strtok($m[1], '?#'));

            return $target && is_file($target) && filesize($target) < 600 * 1024 && str_starts_with($target, realpath(public_path()))
                ? 'url(' . self::dataUri($target) . ')'
                : $m[0];
        }, file_get_contents($file));
    }

    private static function dataUri(string $file): string
    {
        $types = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'svg' => 'image/svg+xml', 'webp' => 'image/webp', 'woff' => 'font/woff', 'woff2' => 'font/woff2', 'ttf' => 'font/ttf', 'eot' => 'application/vnd.ms-fontobject'];

        return 'data:' . ($types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream') . ';base64,' . base64_encode(file_get_contents($file));
    }
}
