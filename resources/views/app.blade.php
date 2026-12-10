<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#f5f5ef">
    <link rel="icon" type="image/png" sizes="128x128" href="/images/campus-store-favicon.png">
    @isset($socialMeta)
        <title data-inertia="">{{ $socialMeta['title'] }}</title>
        <meta data-inertia="description" name="description" content="{{ $socialMeta['description'] }}">
        <meta data-inertia="og-type" property="og:type" content="website">
        <meta data-inertia="og-site-name" property="og:site_name" content="Campus Marketplace">
        <meta data-inertia="og-title" property="og:title" content="{{ $socialMeta['title'] }}">
        <meta data-inertia="og-description" property="og:description" content="{{ $socialMeta['description'] }}">
        <meta data-inertia="og-image" property="og:image" content="{{ $socialMeta['imageUrl'] }}">
        <meta data-inertia="og-url" property="og:url" content="{{ $socialMeta['url'] }}">
    @endisset
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    <x-inertia::head />
</head>
<body>
    <x-inertia::app />
</body>
</html>
