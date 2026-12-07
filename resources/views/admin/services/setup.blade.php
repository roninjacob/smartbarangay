@extends('layouts.authenticated')
{{-- Shell of the guided "Service setup" (06C): steps on top, the step's page, and the setup checklist beside it.
     A step page fills "setup" (and optionally "setup-aside" under the checklist); "setup-wide" pages such as
     the layout designer use the full width without the checklist. --}}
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
