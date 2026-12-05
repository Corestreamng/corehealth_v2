{{-- Search engine and AI metadata for the welcome page. Data: App\Services\Seo\SeoService. --}}
@php
    $seoIndexing = $seo->homeIndexing(request(), $isBranded);
    $seoTitle = $isBranded ? $seo->facilityTitle() : $seo->productTitle();
    $seoDescription = $isBranded ? $seo->facilityMetaDescription() : $seo->productMetaDescription();
    $seoImage = $isBranded ? ($seo->logoUrl() ?? $seo->productImageUrl()) : $seo->productImageUrl();
    $seoSiteName = $isBranded ? $seo->facilityName() : config('seo.product.full_name');
    $seoCodes = $seo->verificationCodes();
    $seoJsonLd = $isBranded ? $seo->facilityJsonLd() : $seo->productJsonLd();
@endphp
<title>{{ $seoTitle }}</title>
<meta name="description" content="{{ $seoDescription }}" />
<meta name="robots" content="{{ $seoIndexing['robots'] }}" />
<link rel="canonical" href="{{ $seoIndexing['canonical'] }}" />
<meta name="theme-color" content="{{ $isBranded ? ($hosColor ?: '#123B5D') : '#0b1f3a' }}" />
<meta name="application-name" content="{{ $seoSiteName }}" />
<meta name="generator" content="CoreHealth EMR by CorestreamNG" />
@if($isBranded && $seo->faviconUrl())
<link rel="icon" href="{{ $seo->faviconUrl() }}" />
@else
{{-- Official CoreHealth EMR icon --}}
<link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/brand/favicon-32.png') }}" />
<link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/brand/corehealth-mark-192.png') }}" />
<link rel="apple-touch-icon" href="{{ asset('images/brand/apple-touch-icon.png') }}" />
@endif
<link rel="alternate" type="text/markdown" href="{{ url('/llms.txt') }}" title="Summary for AI assistants" />
@if($seoCodes['google'])
<meta name="google-site-verification" content="{{ $seoCodes['google'] }}" />
@endif
@if($seoCodes['bing'])
<meta name="msvalidate.01" content="{{ $seoCodes['bing'] }}" />
@endif
<meta property="og:type" content="website" />
<meta property="og:site_name" content="{{ $seoSiteName }}" />
<meta property="og:title" content="{{ $seoTitle }}" />
<meta property="og:description" content="{{ $seoDescription }}" />
<meta property="og:url" content="{{ $seoIndexing['canonical'] }}" />
<meta property="og:locale" content="en_NG" />
@if($seoImage)
<meta property="og:image" content="{{ $seoImage }}" />
@unless($isBranded)
<meta property="og:image:width" content="1200" />
<meta property="og:image:height" content="630" />
<meta property="og:image:alt" content="CoreHealth EMR by CorestreamNG logo" />
@endunless
<meta name="twitter:image" content="{{ $seoImage }}" />
@endif
<meta name="twitter:card" content="{{ $isBranded ? 'summary' : 'summary_large_image' }}" />
<meta name="twitter:title" content="{{ $seoTitle }}" />
<meta name="twitter:description" content="{{ $seoDescription }}" />
@unless($isBranded)
<meta name="twitter:site" content="@corestreamng" />
@endunless
<script type="application/ld+json">{!! json_encode($seoJsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
