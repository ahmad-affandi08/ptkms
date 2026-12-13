@php
    $isAdmin = str_starts_with($page['component'], 'admin/');
    $isMobile = str_starts_with($page['component'], 'admin/m/');
    $site = \App\Models\Setting::get();
    $org = array_filter([
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => $site['company_name'] ?? config('app.name'),
        'url' => config('app.url'),
        'logo' => asset('images/logo-mark.png'),
        'email' => $site['email'] ?? null,
        'telephone' => $site['phone'] ?? null,
        'address' => isset($site['address']) ? ['@type' => 'PostalAddress', 'streetAddress' => $site['address'], 'addressCountry' => 'ID'] : null,
        'sameAs' => array_values(array_filter($site['social'] ?? [])) ?: null,
    ]);
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" @if ($isAdmin) data-admin @endif>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1{{ $isMobile ? ', viewport-fit=cover' : '' }}">
        <meta name="theme-color" content="{{ $isMobile ? '#b83336' : '#f6f6f4' }}">
        @if ($isMobile)
            <link rel="manifest" href="{{ route('admin.mobile.manifest') }}">
            <meta name="mobile-web-app-capable" content="yes">
            <meta name="apple-mobile-web-app-capable" content="yes">
            <meta name="apple-mobile-web-app-title" content="KMS">
            <meta name="apple-mobile-web-app-status-bar-style" content="default">
        @endif

        <link rel="icon" href="/favicon.ico" sizes="any">
        <link rel="icon" href="/images/icon-192.png" type="image/png" sizes="192x192">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @if ($isAdmin)
            <meta name="robots" content="noindex, nofollow">
        @else
            <script type="application/ld+json">{!! json_encode($org, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) !!}</script>

            {{-- Animasi aktif: sembunyikan hero sebelum JS jalan supaya tidak berkedip (lihat app.css). --}}
            <script>matchMedia('(prefers-reduced-motion: reduce)').matches || document.documentElement.classList.add('motion')</script>
        @endif

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        <x-inertia::head>
            <title>{{ $site['short_name'] ?? config('app.name') }}</title>
        </x-inertia::head>
    </head>
    <body class="font-sans antialiased">
        <x-inertia::app />
    </body>
</html>
