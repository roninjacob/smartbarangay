@extends('layouts.app')
@section('title', $pageTitle ?? $roleLabel.' Dashboard')
@section('body-class', 'sb-app')

@section('content')
@php
    $shellUser = auth()->user();
    $shellPicture = $shellUser->ownedProfilePicturePath() ? route($shellUser->role->value.'.profile.picture') : null;
    $shellIsAdmin = $shellUser->role === \App\Enums\UserRole::Admin;
@endphp
{{-- The app shell of docs/design/direction-d.html: a white sidebar (an off-canvas drawer below 992px) and a topbar
     with the page title, the request search (Admin), the theme switch, the bell and the account button. --}}
<div class="app-shell app-role-{{ $shellUser->role->value }}">
    <aside class="app-sidebar offcanvas-lg offcanvas-start" tabindex="-1" id="app-sidebar" aria-labelledby="app-sidebar-heading">
        <div class="app-sidebar-brand">
            @include('partials.brand')
            <button type="button" class="btn-close d-lg-none" data-bs-dismiss="offcanvas" data-bs-target="#app-sidebar" aria-label="Close navigation"></button>
        </div>
        <h2 id="app-sidebar-heading" class="visually-hidden">{{ $roleLabel }} Area</h2>
        <div class="app-sidebar-body" data-app-sidebar-scroll>
            <x-app-navigation :groups="$navigation" :role-label="$roleLabel"/>
        </div>
        {{-- Restore the navigation scroll position before first paint so the sidebar never jumps between pages. --}}
        <script>try{var n=document.querySelector('[data-app-sidebar-scroll]'),s=sessionStorage.getItem('sb-nav-scroll');if(n&&s)n.scrollTop=+s;}catch(e){}</script>
        <button type="button" class="app-sidebar-user" data-bs-toggle="modal" data-bs-target="#account-summary" aria-label="Open your account overview">
            <span class="app-avatar" aria-hidden="true">@if($shellPicture)<img src="{{ $shellPicture }}" alt="">@else{{ $shellUser->initials() }}@endif</span>
            <span class="app-sidebar-user-text"><strong>{{ $shellUser->name }}</strong><small>{{ $roleLabel }}</small></span>
        </button>
    </aside>

    <div class="app-workspace">
        <header class="app-topbar" data-app-topbar>
            <div class="app-topbar-start">
                <button type="button" class="app-icon-button app-menu-button d-lg-none" data-bs-toggle="offcanvas" data-bs-target="#app-sidebar" aria-controls="app-sidebar" aria-label="Open navigation"><x-app-icon name="menu"/></button>
                <button type="button" class="app-icon-button app-rail-toggle" data-app-rail-toggle aria-controls="app-sidebar" aria-expanded="true" aria-label="Collapse navigation"><x-app-icon name="sidebar"/></button>
                <div class="app-title">
                    @hasSection('breadcrumbs')
                        <nav class="app-breadcrumbs" aria-label="Breadcrumb"><ol>@yield('breadcrumbs')</ol></nav>
                    @endif
                    <h1>{{ $pageHeading ?? 'Dashboard' }}</h1>
                </div>
            </div>
            <div class="app-header-actions">
                @if($shellIsAdmin)
                    <form class="app-search" method="GET" action="{{ route('admin.reservations.index') }}" role="search">
                        <label class="visually-hidden" for="app-search-input">Search requests or residents</label>
                        <x-app-icon name="search"/>
                        <input id="app-search-input" name="search" type="search" maxlength="255" placeholder="Search requests or residents" autocomplete="off">
                    </form>
                @endif
                <x-theme-toggle/>
                @include('partials.notification-bell')
                <button type="button" class="app-user-button" data-bs-toggle="modal" data-bs-target="#account-summary" aria-label="View your profile overview">
                    <span class="app-avatar" aria-hidden="true">@if($shellPicture)<img src="{{ $shellPicture }}" alt="">@else{{ $shellUser->initials() }}@endif</span>
                </button>
            </div>
        </header>

        <main id="main-content" class="app-main" tabindex="-1">
            @yield('dashboard')
            <footer class="app-footer">SmartBarangay &middot; Barangay Calayo, Nasugbu, Batangas</footer>
        </main>
    </div>
</div>
{{-- Every flash message is a toast (success after a redirect, or the first validation problem). The text is
     server-rendered, so it is there without JavaScript; toast.js slides it in and out. --}}
<div class="ui-toasts" id="ui-toasts" aria-live="polite">
    @if(session('status'))<x-ui.toast title="Done" :message="session('status')"/>@endif
    @if($errors->any())<x-ui.toast tone="error" title="Not saved" :message="$errors->first()"/>@endif
</div>
@if($shellUser->role === \App\Enums\UserRole::Resident)
    <x-resident-mobile-navigation/>
@endif
<x-account-summary :user="$shellUser" :role-label="$roleLabel"/>
<x-ui.confirm-dialog/>
@if($shellIsAdmin)
    @include('partials.admin-attention-popup')
@endif
@endsection
