<!DOCTYPE html>
{{-- Shared error page (06H). Self-contained on purpose: no database, no signed-in user, no Vite build, no external
     fonts. Colours are the design tokens from resources/css/tokens.css; the theme comes from this browser only. --}}
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#1E4E8C">
    <title>@yield('title') · SmartBarangay</title>
    {{-- Same order as errorPageTheme() in resources/js/theme-toggle-helpers.js: account copy, browser choice, OS. --}}
    <script>document.documentElement.classList.add('js');try{var s=localStorage,a=s.getItem('smartbarangay-account-theme'),b=s.getItem('smartbarangay-theme'),ok=function(v){return v==='light'||v==='dark';};document.documentElement.setAttribute('data-bs-theme',ok(a)?a:ok(b)?b:(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'));}catch(e){}</script>
    <style>
        :root { --page: #F4F7FB; --surface: #FFFFFF; --soft: #F7F9FC; --border: #E1E7F0; --ink: #14213D; --text: #344257; --muted: #566479;
            --primary: #1E4E8C; --primary-strong: #14396B; --on-primary: #FFFFFF; --tint: #EAF1FA; --accent: #E0B14A; --accent-text: #7D5608;
            --accent-tint: #FBF3E0; --focus: #1E4E8C; color-scheme: light; }
        :root[data-bs-theme="dark"] { --page: #0B1322; --surface: #121C30; --soft: #0F182A; --border: #22314B; --ink: #EEF3FA; --text: #C9D4E3;
            --muted: #A1AFC4; --primary: #9CC0F2; --primary-strong: #C2D8F7; --on-primary: #0B1322; --tint: #18294A; --accent: #E8C068;
            --accent-text: #EBC772; --accent-tint: #2A2414; --focus: #9CC0F2; color-scheme: dark; }
        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; }
        body { display: grid; min-height: 100vh; place-items: center; padding: 24px 16px; background: radial-gradient(1200px 500px at 50% -10%, var(--tint), transparent 70%), var(--page);
            color: var(--text); font: 16px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
        main { width: 100%; max-width: 520px; }
        .brand { display: inline-flex; align-items: center; gap: 10px; margin: 0 0 18px; color: var(--ink); text-decoration: none; }
        .brand img { width: 40px; height: 40px; }
        .brand strong { display: block; font-size: 18px; letter-spacing: -.01em; }
        .brand strong span { color: var(--accent-text); }
        .brand small { display: block; color: var(--muted); font-size: 12.5px; }
        .card { padding: 32px 28px; border: 1px solid var(--border); border-radius: 20px; background: var(--surface); box-shadow: 0 18px 40px -24px rgba(20, 33, 61, .35); }
        .top { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 18px; }
        .icon { display: grid; width: 56px; height: 56px; place-items: center; border-radius: 16px; background: var(--tint); color: var(--primary); }
        .icon svg { width: 28px; height: 28px; }
        .code { padding: 4px 12px; border-radius: 999px; background: var(--accent-tint); color: var(--accent-text); font-size: 13px; font-weight: 700; letter-spacing: .04em; }
        h1 { margin: 0 0 8px; color: var(--ink); font-size: clamp(22px, 5vw, 28px); line-height: 1.25; letter-spacing: -.01em; }
        p { margin: 0 0 6px; }
        .hint { color: var(--muted); font-size: 14px; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 22px; }
        .btn { display: inline-flex; min-height: 44px; align-items: center; justify-content: center; padding: 10px 18px; border: 1px solid var(--primary); border-radius: 12px;
            font: inherit; font-weight: 700; text-decoration: none; cursor: pointer; }
        .btn-primary { background: var(--primary); color: var(--on-primary); }
        .btn-primary:hover { background: var(--primary-strong); border-color: var(--primary-strong); }
        .btn-secondary { background: transparent; color: var(--primary); }
        .btn-secondary:hover { background: var(--tint); }
        a:focus-visible, button:focus-visible { outline: 3px solid var(--focus); outline-offset: 2px; }
        [data-back] { display: none; }
        .js [data-back] { display: inline-flex; }
        footer { margin-top: 18px; color: var(--muted); font-size: 12.5px; text-align: center; }
        @media (max-width: 479.98px) { .card { padding: 24px 18px; } .btn { flex: 1 1 100%; } }
    </style>
</head>
<body>
<main id="main-content">
    <a class="brand" href="{{ $errorHome['url'] }}"><img src="{{ asset('images/smartbarangay-mark.svg') }}" alt="" width="40" height="40"><span><strong>Smart<span>Barangay</span></strong><small>Barangay Calayo · Nasugbu, Batangas</small></span></a>
    <section class="card" aria-labelledby="error-title">
        <div class="top">
            <span class="icon" aria-hidden="true">@yield('icon')</span>
            <span class="code">Error @yield('code')</span>
        </div>
        <h1 id="error-title">@yield('heading')</h1>
        @yield('message')
        <div class="actions">
            @hasSection('primary')
                @yield('primary')
            @else
                <a class="btn btn-primary" href="{{ $errorHome['url'] }}">{{ $errorHome['label'] }}</a>
            @endif
            <button type="button" class="btn btn-secondary" data-back onclick="history.back()">Go back</button>
        </div>
    </section>
    <footer>SmartBarangay · Barangay Calayo, Nasugbu, Batangas</footer>
</main>
</body>
</html>
