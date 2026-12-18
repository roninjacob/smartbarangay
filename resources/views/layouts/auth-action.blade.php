@extends('layouts.app')

{{-- Card sa gitna para sa verification, throttling, expired-link at access pages. --}}
@section('content')
<main id="main-content" class="auth-page au-center @yield('shell-class')" data-auth-page>
    @include('partials.auth-scene')
    <x-ui.sky-light class="au-light"/>
    <x-theme-toggle class="au-theme-corner" />
    <div class="au-center-inner">
        <a class="au-lockup scene-sky" href="{{ route('home') }}"><x-brand-mark/><span><strong>Smart<span class="sb-wordmark-gold">Barangay</span></strong><small>Barangay Calayo &middot; Nasugbu, Batangas</small></span></a>
        <section class="au-card u-spot" aria-labelledby="auth-heading">
            <x-auth-symbol :type="$icon ?? 'mail'" />
            <h1 id="auth-heading">@yield('heading')</h1>
            @hasSection('description')<p class="au-card-lead">@yield('description')</p>@endif
            @yield('form')
        </section>
        <p class="au-center-foot scene-sky">SmartBarangay &middot; Barangay Calayo, Nasugbu, Batangas</p>
    </div>
</main>
@endsection
