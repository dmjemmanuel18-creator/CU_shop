<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#087451">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="apple-touch-icon" sizes="192x192" href="/images/pwa-icon-192.png?v=3">
    <link rel="icon" type="image/png" sizes="128x128" href="/images/campus-store-favicon.png">
    @isset($socialMeta)
        <title data-inertia="">{{ $socialMeta['title'] }}</title>
        <meta data-inertia="description" name="description" content="{{ $socialMeta['description'] }}">
        <link rel="canonical" href="{{ $socialMeta['url'] }}">
        <meta data-inertia="og-type" property="og:type" content="{{ $socialMeta['type'] ?? 'website' }}">
        <meta data-inertia="og-site-name" property="og:site_name" content="Campus Marketplace">
        <meta data-inertia="og-title" property="og:title" content="{{ $socialMeta['title'] }}">
        <meta data-inertia="og-description" property="og:description" content="{{ $socialMeta['description'] }}">
        <meta data-inertia="og-image" property="og:image" content="{{ $socialMeta['imageUrl'] }}">
        <meta data-inertia="og-url" property="og:url" content="{{ $socialMeta['url'] }}">
        @if (!empty($socialMeta['priceAmount']))
            <meta property="product:price:amount" content="{{ $socialMeta['priceAmount'] }}">
            <meta property="product:price:currency" content="{{ $socialMeta['priceCurrency'] ?? 'NGN' }}">
        @endif
        <meta name="twitter:card" content="summary_large_image">
        <meta name="twitter:title" content="{{ $socialMeta['title'] }}">
        <meta name="twitter:description" content="{{ $socialMeta['description'] }}">
        <meta name="twitter:image" content="{{ $socialMeta['imageUrl'] }}">
        @if (!empty($socialMeta['jsonLd']))
            <script type="application/ld+json">{!! json_encode($socialMeta['jsonLd'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
        @endif
    @endisset
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    <x-inertia::head />
</head>
<body>
    <x-inertia::app />
</body>
</html>
