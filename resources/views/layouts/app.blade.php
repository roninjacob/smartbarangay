<!DOCTYPE html>
<html lang="en" data-bs-theme="{{ auth()->user()?->preferredTheme() ?? 'light' }}" data-daypart="{{ $dayPart }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#1E4E8C">
    <link rel="icon" type="image/svg+xml" href="{{ \App\Support\VersionedAsset::url('images/smartbarangay-mark.svg') }}">
    @php
        // Preload the Latin subset of Plus Jakarta Sans so the first paint already uses it (no swap reflow).
        try { $fontPreload = \Illuminate\Support\Facades\Vite::asset('node_modules/@fontsource-variable/plus-jakarta-sans/files/plus-jakarta-sans-latin-wght-normal.woff2'); } catch (\Throwable) { $fontPreload = null; }
    @endphp
    @if($fontPreload)<link rel="preload" href="{{ $fontPreload }}" as="font" type="font/woff2" crossorigin>@endif
    <title>@yield('title', 'SmartBarangay') · Barangay Calayo</title>
    @unless(auth()->user()?->is_active && auth()->user()?->hasVerifiedEmail())
    {{--
        Bisita na walang naka-save na account preference: ina-apply ang theme na pinili sa browser bago
        mag-paint.
    --}}
    <script>try{if(localStorage.getItem('smartbarangay-theme')==='dark')document.documentElement.setAttribute('data-bs-theme','dark');}catch(e){}</script>
    @endunless
    {{--
        Lapad ng sidebar bago ang unang paint: icon rail mula 992px hanggang 1199px maliban kung iba ang
        pinili (parehong rule ng sidebarIsRail() sa resources/js/shell-helpers.js).
    --}}
    <script>try{var w=innerWidth,p=localStorage.getItem('sb-sidebar');if(w>=992&&(p==='rail'||(p!=='full'&&w<1200)))document.documentElement.setAttribute('data-sidebar-rail','');}catch(e){}</script>
    {{--
        Tumatakbo lang ang motion kapag may JavaScript (motion.css): nakatago muna ang reveal items; kapag
        hindi nagsimula ang motion script sa loob ng 2.5s (naglalagay ito ng .motion-ready), ipinapakita
        lahat.
    --}}
    <script>(function(r){r.classList.add('js');setTimeout(function(){if(!r.classList.contains('motion-ready'))r.classList.add('reveal-timeout');},2500);})(document.documentElement);</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="civic-ui civic-refined @yield('body-class')">
    <a class="skip-link" href="#main-content">Skip to main content</a>
    @yield('content')
    @stack('modals')
</body>
</html>
