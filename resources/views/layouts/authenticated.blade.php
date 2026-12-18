@extends('layouts.app')
@section('title', $pageTitle ?? $roleLabel.' Dashboard')
@section('body-class', 'sb-app')

@section('content')
@php
    $shellUser = auth()->user();
    $shellPicture = $shellUser->ownedProfilePicturePath() ? route($shellUser->role->value.'.profile.picture') : null;
    $shellIsAdmin = $shellUser->role === \App\Enums\UserRole::Admin;
@endphp
{{--
    App shell: puting sidebar (off-canvas drawer sa ilalim ng 992px) at topbar na may page title, request
    search (Admin), theme switch, bell at account menu.
--}}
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
        {{--
            Ibinabalik ang scroll position ng navigation bago ang unang paint para hindi tumalon ang sidebar.
        --}}
        <script>try{var n=document.querySelector('[data-app-sidebar-scroll]'),s=sessionStorage.getItem('sb-nav-scroll');if(n&&s)n.scrollTop=+s;}catch(e){}</script>
        <x-account-menu :user="$shellUser" :role-label="$roleLabel" :picture="$shellPicture" placement="sidebar"/>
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
                    {{--
                        Smart search: live na suggestions na naka-group (global-search.js); kapag walang
                        JavaScript, binubuksan ng form ang full results page. Sa phone, full-width sheet ang
                        binubuksan ng icon button.
                    --}}
                    <button type="button" class="app-icon-button gs-open" data-gs-open aria-controls="app-search" aria-expanded="false" aria-label="Search"><x-app-icon name="search"/></button>
                    <div class="gs" id="app-search" data-global-search data-suggest-url="{{ route('admin.search.suggest') }}">
                        <form class="app-search" method="GET" action="{{ route('admin.search.index') }}" role="search">
                            <label class="visually-hidden" for="app-search-input">Search requests, residents or pages</label>
                            <x-app-icon name="search"/>
                            <input id="app-search-input" name="q" type="search" maxlength="100" placeholder="Search requests or residents" autocomplete="off"
                                   role="combobox" aria-autocomplete="list" aria-haspopup="listbox" aria-expanded="false" aria-controls="gs-listbox" aria-describedby="gs-hint">
                            <span class="gs-spinner" data-gs-spinner hidden></span>
                            <kbd class="gs-kbd" aria-hidden="true">Ctrl K</kbd>
                            <button type="button" class="gs-close" data-gs-close aria-label="Close search"><x-app-icon name="close"/></button>
                        </form>
                        <span class="visually-hidden" id="gs-hint">Type at least 2 characters. Use the up and down arrows to choose a suggestion and Enter to open it.</span>
                        <div class="gs-popover" data-gs-popover hidden>
                            <div class="gs-listbox" id="gs-listbox" role="listbox" aria-label="Search suggestions" data-gs-listbox></div>
                            <div class="gs-message" data-gs-message hidden></div>
                            <div class="gs-footer" data-gs-footer></div>
                        </div>
                        <span class="visually-hidden" role="status" aria-live="polite" data-gs-status></span>
                        <div hidden data-gs-quick>
                            <a href="{{ route('admin.reservations.index') }}" data-icon="document" data-hint="Review and release">Requests</a>
                            <a href="{{ route('admin.users.index') }}" data-icon="users" data-hint="Accounts and residency">Residents</a>
                            <a href="{{ route('admin.schedules.calendar') }}" data-icon="calendar" data-hint="Days and time slots">Schedules</a>
                            <a href="{{ route('admin.activity-log.index') }}" data-icon="history" data-hint="Who did what">Activity log</a>
                        </div>
                        @foreach(['document', 'users', 'arrow', 'history', 'calendar'] as $gsIcon)<template data-gs-icon="{{ $gsIcon }}"><x-app-icon :name="$gsIcon"/></template>@endforeach
                    </div>
                @endif
                <x-theme-toggle/>
                @include('partials.notification-bell')
                <x-account-menu :user="$shellUser" :role-label="$roleLabel" :picture="$shellPicture"/>
            </div>
        </header>

        <main id="main-content" class="app-main" tabindex="-1">
            @yield('dashboard')
            <footer class="app-footer">
                <strong>Smart<span>Barangay</span></strong>
                <span><x-app-icon name="pin"/>Barangay Calayo, Nasugbu, Batangas</span>
                <a href="#main-content">Back to top <x-app-icon name="arrow"/></a>
            </footer>
        </main>
    </div>
</div>
{{--
    Toast ang bawat flash message (success pagkatapos ng redirect, o ang unang validation problem). Galing sa
    server ang text kaya nandiyan kahit walang JavaScript; toast.js ang nagpapasok at naglalabas.
--}}
<div class="ui-toasts" id="ui-toasts" aria-live="polite">
    @if(session('status'))<x-ui.toast title="Done" :message="session('status')"/>@endif
    @if(session('session_expired'))<x-ui.toast tone="error" title="Not sent yet" :message="session('session_expired')"/>@endif
    @if($errors->any())<x-ui.toast tone="error" title="Not saved" :message="$errors->first()"/>
    @elseif($errors->passwordChange->any())<x-ui.toast tone="error" title="Password not changed" :message="$errors->passwordChange->first()"/>@endif
</div>
@if($shellUser->role === \App\Enums\UserRole::Resident)
    <x-resident-mobile-navigation :user="$shellUser" :picture="$shellPicture"/>
@endif
<x-ui.confirm-dialog/>
<x-ui.draft-banner :user="$shellUser->id"/>
@include('partials.idle-dialog')
@if($shellIsAdmin)
    @include('partials.admin-attention-popup')
@else
    @include('partials.resident-notices')
@endif
@endsection
