{{-- Layout ng guided Service setup. --}}
@extends('layouts.authenticated')
{{--
    Shell ng guided "Service setup": steps sa taas, page ng step, at setup checklist sa tabi. Pinupuno ng step
    page ang "setup" (at "setup-aside" sa ilalim ng checklist kung kailangan); ang "setup-wide" pages gaya ng
    layout designer ay buong lapad nang walang checklist.
--}}
@section('breadcrumbs')<li><a href="{{ route('admin.services.index') }}">Services &amp; documents</a></li>@endsection
@section('dashboard')
<div class="sv-setup">
    <x-ui.setup-steps :setup="$setup"/>
    @hasSection('setup-wide')
        @yield('setup-wide')
    @else
        <div class="sv-setup-grid">
            <div class="sv-setup-main">@yield('setup')</div>
            <x-ui.setup-checklist :setup="$setup">@yield('setup-aside')</x-ui.setup-checklist>
        </div>
    @endif
</div>
@endsection
