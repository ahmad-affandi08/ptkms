@php
    $admin = request()->routeIs('admin.*') || (config('app.admin_domain') && request()->getHost() === config('app.admin_domain'));
    $home = $admin && auth()->check() && \Illuminate\Support\Facades\Route::has('admin.dashboard') ? route('admin.dashboard') : url('/');
    $previous = url()->previous();
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('code') · @yield('title') | {{ config('app.name') }}</title>
    <link rel="icon" href="/favicon.ico" sizes="any">
    <style>
        :root { color-scheme: light dark; --bg: #f6f6f4; --fg: #1c1b19; --muted: #5d5a55; --card: #fff; --line: #e3e1dc; --brand: #e06a1a; }
        @media (prefers-color-scheme: dark) { :root { --bg: #161513; --fg: #f1efea; --muted: #a8a49c; --card: #201f1c; --line: #34322e; } }
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px 16px; background: var(--bg); color: var(--fg); font: 16px/1.55 system-ui, -apple-system, "Segoe UI", sans-serif; }
        main { width: 100%; max-width: 460px; background: var(--card); border: 1px solid var(--line); border-radius: 12px; padding: 28px 24px; }
        img { height: 36px; display: block; margin-bottom: 20px; }
        .code { font-size: .8rem; font-weight: 700; letter-spacing: .14em; color: var(--brand); }
        h1 { margin: 4px 0 8px; font-size: 1.5rem; line-height: 1.25; }
        p { margin: 0 0 20px; color: var(--muted); }
        .actions { display: flex; flex-wrap: wrap; gap: 8px; }
        a.btn { display: inline-block; padding: 10px 16px; border-radius: 8px; border: 1px solid var(--line); color: var(--fg); text-decoration: none; font-weight: 600; min-height: 44px; }
        a.btn.primary { background: var(--brand); border-color: var(--brand); color: #fff; }
        a.btn:focus-visible { outline: 3px solid var(--brand); outline-offset: 2px; }
    </style>
</head>
<body>
<main role="main">
    <img src="/images/logo-medical.png" alt="{{ config('app.name') }}">
    <div class="code">@yield('code')</div>
    <h1>@yield('title')</h1>
    <p>@yield('message')</p>
    <div class="actions">
        <a class="btn primary" href="{{ $home }}">{{ $admin ? 'Ke dasbor' : 'Ke beranda' }}</a>
        @if ($previous && $previous !== url()->current())
            <a class="btn" href="{{ $previous }}">Kembali</a>
        @endif
    </div>
</main>
</body>
</html>
