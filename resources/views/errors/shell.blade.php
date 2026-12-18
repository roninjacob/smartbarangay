<!DOCTYPE html>
{{--
    Shared na error page. Sadyang walang dependency: walang database, naka-sign in na user, Vite build o
    external fonts. Galing sa resources/css/tokens.css ang kulay; sa browser na ito lang galing ang theme.
--}}
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <meta name="theme-color" content="#1E4E8C">
    <title>@yield('title') · SmartBarangay</title>
    {{--
        Parehong order ng errorPageTheme() sa resources/js/theme-toggle-helpers.js: account copy, pinili sa
        browser, OS.
    --}}
    <script>document.documentElement.classList.add('js');try{var s=localStorage,a=s.getItem('smartbarangay-account-theme'),b=s.getItem('smartbarangay-theme'),ok=function(v){return v==='light'||v==='dark';};document.documentElement.setAttribute('data-bs-theme',ok(a)?a:ok(b)?b:(matchMedia('(prefers-color-scheme: dark)').matches?'dark':'light'));}catch(e){}
        /* Day or night in Barangay Calayo (UTC+8), as App\Support\DayPart: the sun from 6 AM to 6 PM. */
        var h=(new Date().getUTCHours()+8)%24;if(h<6||h>=18)document.documentElement.setAttribute('data-sky','night');</script>
    <style>
        :root { --page: #F4F7FB; --surface: #FFFFFF; --soft: #F7F9FC; --border: #E1E7F0; --ink: #14213D; --text: #344257; --muted: #566479;
            --primary: #1E4E8C; --primary-strong: #14396B; --on-primary: #FFFFFF; --tint: #EAF1FA; --accent: #E0B14A; --accent-text: #7D5608;
            --accent-tint: #FBF3E0; --focus: #1E4E8C;
            --sky: linear-gradient(180deg, #BFDDF8 0%, #E6F1FB 58%, #FDF1D4 100%); --hill: #7FA3CF; --hill-near: #4F7DB3; --sea: #2E6FA8; --sea-deep: #1E4E8C; --foam: rgb(255 255 255 / 75%); --digits: #1E4E8C; --digits-edge: #FFFFFF; color-scheme: light; }
        :root[data-sky="night"], :root[data-bs-theme="dark"] { --sky: linear-gradient(180deg, #0B1530 0%, #1A2C5E 62%, #39407C 100%); --hill: #2B3F72; --hill-near: #1D3160; --sea: #1B3C6C; --sea-deep: #0F2549; --foam: rgb(156 195 240 / 45%); --digits: #F4CD6B; --digits-edge: #14213D; }
        :root[data-bs-theme="dark"] { --page: #0B1322; --surface: #121C30; --soft: #0F182A; --border: #22314B; --ink: #EEF3FA; --text: #C9D4E3;
            --muted: #A1AFC4; --primary: #9CC0F2; --primary-strong: #C2D8F7; --on-primary: #0B1322; --tint: #18294A; --accent: #E8C068;
            --accent-text: #EBC772; --accent-tint: #2A2414; --focus: #9CC0F2; color-scheme: dark; }
        *, *::before, *::after { box-sizing: border-box; }
        html, body { margin: 0; min-height: 100%; }
        body { display: grid; min-height: 100vh; place-items: center; padding: 24px 16px; background: radial-gradient(1200px 500px at 50% -10%, var(--tint), transparent 70%), var(--page);
            color: var(--text); font: 16px/1.55 system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif; }
        main { width: 100%; max-width: 640px; }
        .brand { display: inline-flex; align-items: center; gap: 10px; margin: 0 0 18px; color: var(--ink); text-decoration: none; }
        .brand img { width: 40px; height: 40px; }
        .brand strong { display: block; font-size: 18px; letter-spacing: -.01em; }
        .brand strong span { color: var(--accent-text); }
        .brand small { display: block; color: var(--muted); font-size: 12.5px; }
        .card { overflow: hidden; border: 1px solid var(--border); border-radius: 24px; background: linear-gradient(90deg, #1E4E8C, #E0B14A 55%, #2F8A6A) top / 100% 4px no-repeat, radial-gradient(70% 60% at 100% 100%, var(--accent-tint), transparent 70%), var(--surface); box-shadow: 0 30px 60px -30px rgba(20, 33, 61, .45); }
        .scene { position: relative; height: 230px; margin-top: 4px; overflow: hidden; background: var(--sky); }
        .scene svg { position: absolute; inset: 0; width: 100%; height: 100%; }
        .digits { fill: var(--digits); stroke: var(--digits-edge); stroke-width: 10; stroke-linejoin: round; paint-order: stroke; font: 900 150px/1 system-ui, -apple-system, "Segoe UI", Roboto, Arial, sans-serif; letter-spacing: -4px; }
        .night { display: none; }
        :is([data-sky="night"], [data-bs-theme="dark"]) .night { display: inline; }
        :is([data-sky="night"], [data-bs-theme="dark"]) .day { display: none; }
        .body { position: relative; padding: 46px 32px 30px; }
        .icon { position: absolute; top: -34px; left: 32px; display: grid; width: 68px; height: 68px; place-items: center; border: 4px solid var(--surface); border-radius: 22px; background: linear-gradient(145deg, #2C66AE, #16386B); color: #FFFFFF; box-shadow: 0 14px 26px -12px rgba(8, 20, 48, .7); }
        .icon svg { width: 30px; height: 30px; }
        .code { position: absolute; top: 12px; right: 32px; padding: 4px 12px; border-radius: 999px; background: var(--accent-tint); color: var(--accent-text); font-size: 13px; font-weight: 700; letter-spacing: .04em; }
        h1 { margin: 0 0 8px; color: var(--ink); font-size: clamp(22px, 5vw, 28px); line-height: 1.25; letter-spacing: -.01em; }
        p { margin: 0 0 6px; }
        .hint { color: var(--muted); font-size: 14px; }
        .actions { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 22px; }
        .btn { display: inline-flex; min-height: 44px; align-items: center; justify-content: center; padding: 10px 18px; border: 1px solid var(--primary); border-radius: 999px;
            font: inherit; font-weight: 700; text-decoration: none; cursor: pointer; transition: transform .18s ease, background-color .18s ease, box-shadow .18s ease; }
        .btn:hover { transform: translateY(-2px); box-shadow: 0 12px 22px -14px rgba(20, 33, 61, .8); }
        .btn-primary { background: var(--primary); color: var(--on-primary); }
        .btn-primary:hover { background: var(--primary-strong); border-color: var(--primary-strong); }
        .btn-secondary { background: transparent; color: var(--primary); }
        .btn-secondary:hover { background: var(--tint); }
        a:focus-visible, button:focus-visible { outline: 3px solid var(--focus); outline-offset: 2px; }
        [data-back] { display: none; }
        .js [data-back] { display: inline-flex; }
        footer { margin-top: 18px; color: var(--muted); font-size: 12.5px; text-align: center; }
        @media (max-width: 479.98px) { .scene { height: 180px; } .body { padding: 44px 20px 24px; } .icon { left: 20px; } .code { right: 20px; } .btn { flex: 1 1 100%; } }
        @media (prefers-reduced-motion: reduce) { .btn { transition: none; } .btn:hover { transform: none; } }
        @media (prefers-reduced-motion: no-preference) {
            .card { animation: rise .6s cubic-bezier(.2, .8, .2, 1) both; }
            .icon { animation: stamp .5s cubic-bezier(.2, .8, .2, 1) .35s backwards; }
            .digit-bob { animation: bob 4s ease-in-out infinite alternate; }
            .waves { animation: waves 9s linear infinite; }
            .waves.is-back { animation-duration: 15s; animation-direction: reverse; }
            .boat { transform-box: fill-box; transform-origin: 50% 90%; animation: rock 3.4s ease-in-out infinite alternate; }
            .boat-trip { animation: trip 26s ease-in-out infinite alternate; }
            .cloud { animation: drift 11s ease-in-out infinite alternate; }
            .rays { transform-box: fill-box; transform-origin: center; animation: spin 60s linear infinite; }
            .star { animation: twinkle 2.4s ease-in-out infinite alternate; }
            .star:nth-child(2n) { animation-delay: -1.3s; }
            .icon svg { animation: nudge 4.5s ease-in-out 1.2s infinite; }
            [data-code="419"] .icon svg, [data-code="429"] .icon svg { animation-name: turn; }
        }
        @keyframes rise { from { opacity: 0; transform: translateY(18px); } }
        @keyframes stamp { from { opacity: 0; transform: scale(.4) rotate(-25deg); } }
        @keyframes bob { from { transform: translateY(4px); } to { transform: translateY(-5px); } }
        @keyframes waves { to { transform: translateX(-80px); } }
        @keyframes rock { from { transform: rotate(-5deg); } to { transform: translateY(-3px) rotate(5deg); } }
        @keyframes trip { to { transform: translateX(-70px); } }
        @keyframes drift { to { transform: translateX(26px); } }
        @keyframes spin { to { transform: rotate(360deg); } }
        @keyframes twinkle { from { opacity: .3; } }
        @keyframes nudge { 0%, 70%, 100% { transform: none; } 76%, 88% { transform: rotate(-12deg); } 82%, 94% { transform: rotate(12deg); } }
        @keyframes turn { 0%, 60% { transform: none; } 80%, 100% { transform: rotate(360deg); } }
    </style>
</head>
<body>
<main id="main-content">
    <a class="brand" href="{{ $errorHome['url'] }}"><img src="{{ asset('images/smartbarangay-mark.svg') }}" alt="" width="40" height="40"><span><strong>Smart<span>Barangay</span></strong><small>Barangay Calayo · Nasugbu, Batangas</small></span></a>
    <section class="card" aria-labelledby="error-title" data-code="@yield('code')">
        {{-- Tabing-dagat ng Calayo na may number ng error na lumulutang sa dagat. Pang-design lang. --}}
        <div class="scene" aria-hidden="true">
            <svg viewBox="0 0 640 230" preserveAspectRatio="xMidYMax slice" focusable="false">
                <g class="day"><circle cx="520" cy="62" r="52" fill="#E0B14A" opacity=".18"/><path class="rays" d="M520 14V4M554 28l7-7M568 62h10M554 96l7 7M520 110v10M486 96l-7 7M472 62h-10M486 28l-7-7" stroke="#E0B14A" stroke-width="5" stroke-linecap="round"/><circle cx="520" cy="62" r="32" fill="#E9B949"/><g fill="#FFFFFF" opacity=".9"><path class="cloud" d="M70 66a16 16 0 0 1 16-16 24 24 0 0 1 45-6 18 18 0 0 1 20 22Z"/><path class="cloud" d="M372 46a12 12 0 0 1 12-12 18 18 0 0 1 33-4 14 14 0 0 1 15 16Z"/></g></g>
                <g class="night"><g fill="#FFFFFF"><circle class="star" cx="60" cy="40" r="2"/><circle class="star" cx="130" cy="76" r="1.600"/><circle class="star" cx="196" cy="28" r="2.200"/><circle class="star" cx="300" cy="20" r="1.600"/><circle class="star" cx="392" cy="44" r="2"/><circle class="star" cx="446" cy="18" r="1.600"/><circle class="star" cx="590" cy="30" r="2.200"/><circle class="star" cx="606" cy="104" r="1.600"/></g><circle cx="520" cy="62" r="50" fill="#F4CD6B" opacity=".12"/><path d="M538 34a32 32 0 1 0 12 44 27 27 0 0 1-12-44Z" fill="#F7DF9C"/></g>
                <path d="M-20 178 96 92l74 50 92-72 118 108Z" fill="var(--hill)"/><path d="M300 178 438 98l62 40 64-38 96 78Z" fill="var(--hill-near)"/>
                <rect y="166" width="640" height="64" fill="var(--sea)"/>
                <path class="waves is-back" d="M-80 172c14-8 26-8 40 0s26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0" fill="none" stroke="var(--foam)" stroke-width="3"/>
                <g class="digit-bob"><text class="digits" x="320" y="186" text-anchor="middle">@yield('code')</text></g>
                <g class="boat-trip"><g class="boat"><path d="M540 120v46h-34Z" fill="#E0B14A"/><path d="M546 130v36h24Z" fill="#FFFFFF"/><path d="M498 172h82l-13 17h-56Z" fill="#B5453A"/></g></g>
                <path d="M-80 190c14-8 26-8 40 0s26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0 26-8 40 0 26 8 40 0v50H-80Z" class="waves" fill="var(--sea-deep)"/>
            </svg>
        </div>
        <div class="body">
        <span class="icon" aria-hidden="true">@yield('icon')</span>
        <span class="code">Error @yield('code')</span>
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
        </div>
    </section>
    <footer>SmartBarangay · Barangay Calayo, Nasugbu, Batangas</footer>
</main>
</body>
</html>
