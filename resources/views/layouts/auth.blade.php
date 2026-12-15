@extends('layouts.app')

{{-- Account forms: the words about SmartBarangay on the left and the form card on the right, over one sky. --}}
@section('content')
@php
    $previewStatuses = collect([
        \App\Enums\ReservationStatus::Pending,
        \App\Enums\ReservationStatus::UnderReview,
        \App\Enums\ReservationStatus::Approved,
        \App\Enums\ReservationStatus::ReadyForPickup,
    ])->map(fn ($status) => ['label' => $status->label(), 'tone' => $status->value])->values();
@endphp
<main id="main-content" class="auth-page au-split @yield('shell-class')" data-auth-page>
    @include('partials.auth-scene')
    <aside class="au-brand scene-sky" aria-label="About SmartBarangay">
        <x-ui.sky-light class="au-light"/>
        <a class="au-lockup" href="{{ route('home') }}"><x-brand-mark/><span><strong>Smart<span class="sb-wordmark-gold">Barangay</span></strong><small>Barangay Calayo &middot; Nasugbu, Batangas</small></span></a>
        <div class="au-brand-body">
            <p class="au-brand-title">@yield('brand-title', 'Request Barangay Calayo documents online.')</p>
            <ul class="au-facts">
                <li><span class="au-fact-icon"><x-app-icon name="qr"/></span>QR ticket after approval</li>
                <li><span class="au-fact-icon"><x-app-icon name="bell"/></span>A notification when your status changes</li>
                <li><span class="au-fact-icon"><x-app-icon name="users"/></span>Residency reviewed by the barangay office</li>
            </ul>
            <div class="au-mini" aria-hidden="true">
                <span class="au-mini-tile"><x-app-icon name="document"/></span>
                <div class="au-mini-text"><small>Your request</small><strong>Status</strong><span class="au-mini-bar"></span></div>
                <span class="au-chip" data-au-status-cycle='@json($previewStatuses)' data-tone="pending">Pending</span>
            </div>
        </div>
    </aside>

    <section class="au-main" aria-labelledby="auth-heading">
        <div class="au-main-inner u-spot">
            <div class="au-topbar">
                <a class="au-back" href="{{ route('home') }}"><span aria-hidden="true">&larr;</span> Back to home</a>
                <x-theme-toggle />
            </div>
            <header class="au-head">
                <span class="au-head-icon" aria-hidden="true"><x-app-icon name="account"/></span>
                <div>
                    <h1 id="auth-heading">@yield('heading')</h1>
                    @hasSection('subtitle')<p>@yield('subtitle')</p>@endif
                </div>
            </header>
            @yield('form')
            <p class="au-help">Need help with your account? Visit the Barangay Calayo office.</p>
        </div>
    </section>
</main>
@endsection
