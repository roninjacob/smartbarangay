@extends('layouts.authenticated')

@section('dashboard')
@php($savedTheme = auth()->user()->preferredTheme())
<div class="user-preferences">
    <x-ui.page-header subtitle="Your appearance preference follows your account when you sign in again."/>
    <div class="ac-grid is-settings">
        <section class="card dashboard-panel" aria-labelledby="appearance-heading">
            <div class="dashboard-panel-heading"><h2 id="appearance-heading"><span class="panel-icon is-indigo" aria-hidden="true"><x-app-icon name="dashboard"/></span>Appearance</h2></div>
            <div class="ac-card-body">
                <p class="app-note mt-0">Choose a light or dark interface. Document previews and printed certificates keep their original appearance.</p>
                @if($errors->any())
                    <div class="alert alert-danger" role="alert"><strong>Your preference was not saved.</strong><ul class="mb-0 mt-2">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
                @endif
                <form method="POST" action="{{ route(auth()->user()->role->value.'.settings.update') }}" data-preferences-form>
                    @csrf
                    @method('PUT')
                    <fieldset class="m-0 p-0 border-0">
                        <legend class="visually-hidden">Interface theme</legend>
                        <div class="rv-options ac-theme-options">
                            <x-ui.option-card name="theme_preference" value="light" id="light-mode" :checked="$savedTheme !== 'dark'" describedby="theme-help">
                                <span class="ac-theme-preview is-light" aria-hidden="true"></span>
                                <span class="rv-option-title">Light mode</span>
                                <span class="rv-option-text">Bright surfaces for daytime use.</span>
                            </x-ui.option-card>
                            <x-ui.option-card name="theme_preference" value="dark" id="dark-mode" :checked="$savedTheme === 'dark'" describedby="theme-help">
                                <span class="ac-theme-preview is-dark" aria-hidden="true"></span>
                                <span class="rv-option-title">Dark mode</span>
                                <span class="rv-option-text">Navy surfaces that are easier at night.</span>
                            </x-ui.option-card>
                        </div>
                    </fieldset>
                    <p class="form-text" id="theme-help">Preview the appearance here, then save to apply it to your account.</p>
                    <div class="ac-form-actions">
                        <p class="app-note me-auto mb-0" role="status" aria-live="polite" data-theme-feedback>Saved appearance: {{ ucfirst($savedTheme) }}.</p>
                        <button type="submit" class="btn btn-primary">Save appearance</button>
                    </div>
                </form>
            </div>
        </section>
        <div class="ac-stack">
            <section class="card dashboard-panel" aria-labelledby="about-settings-heading">
                <div class="dashboard-panel-heading"><h2 id="about-settings-heading"><span class="panel-icon is-teal" aria-hidden="true"><x-app-icon name="globe"/></span>About SmartBarangay</h2></div>
                <div class="ac-card-body">
                    <p class="mt-0">A web-based barangay document reservation system for Barangay Calayo, Nasugbu, Batangas.</p>
                    <dl class="ac-about"><dt>What you can do</dt><dd>Request document services, follow reservation updates, and present your QR ticket for authorized verification.</dd><dt>Account roles</dt><dd>Resident and Admin</dd></dl>
                    <a class="btn btn-outline-primary" href="{{ route('home') }}">Visit public website</a>
                </div>
            </section>
            @if($officials !== null)
                <section class="card dashboard-panel" id="barangay-officials" aria-labelledby="officials-heading">
                    <div class="dashboard-panel-heading"><h2 id="officials-heading"><span class="panel-icon is-indigo" aria-hidden="true"><x-app-icon name="users"/></span>Barangay officials</h2></div>
                    <div class="ac-card-body">
                        <p class="app-note mt-0">Certificates print these names wherever a template uses the Punong Barangay or Barangay Secretary field. Finalized certificates keep the names they were printed with.</p>
                        <form method="POST" action="{{ route('admin.settings.officials.update') }}" class="u-stack">
                            @csrf
                            @method('PUT')
                            <div class="ui-field">
                                <label class="form-label" for="punong_barangay_name">Punong Barangay full name<span class="ui-field-required" aria-hidden="true"> *</span></label>
                                <input id="punong_barangay_name" name="punong_barangay_name" type="text" maxlength="120" required autocomplete="off" @class(['form-control', 'is-invalid' => $errors->officials->has('punong_barangay_name')]) value="{{ old('punong_barangay_name', $officials['punong_barangay_name']) }}" @if($errors->officials->has('punong_barangay_name')) aria-invalid="true" aria-describedby="punong_barangay_name-error" @endif>
                                @if($errors->officials->has('punong_barangay_name'))<p class="invalid-feedback d-block" id="punong_barangay_name-error">{{ $errors->officials->first('punong_barangay_name') }}</p>@endif
                            </div>
                            <div class="ui-field">
                                <label class="form-label" for="barangay_secretary_name">Barangay Secretary full name<span class="ui-field-required" aria-hidden="true"> *</span></label>
                                <input id="barangay_secretary_name" name="barangay_secretary_name" type="text" maxlength="120" required autocomplete="off" @class(['form-control', 'is-invalid' => $errors->officials->has('barangay_secretary_name')]) value="{{ old('barangay_secretary_name', $officials['barangay_secretary_name']) }}" @if($errors->officials->has('barangay_secretary_name')) aria-invalid="true" aria-describedby="barangay_secretary_name-error" @endif>
                                @if($errors->officials->has('barangay_secretary_name'))<p class="invalid-feedback d-block" id="barangay_secretary_name-error">{{ $errors->officials->first('barangay_secretary_name') }}</p>@endif
                            </div>
                            <div class="ac-form-actions">
                                <p class="app-note me-auto mb-0">Required before finalizing a certificate that prints these names.</p>
                                <button type="submit" class="btn btn-primary">Save officials</button>
                            </div>
                        </form>
                    </div>
                </section>
            @endif
            @if(auth()->user()->role === \App\Enums\UserRole::Admin)
                <section class="card dashboard-panel" aria-labelledby="system-controls-heading">
                    <div class="dashboard-panel-heading"><h2 id="system-controls-heading"><span class="panel-icon is-gold" aria-hidden="true"><x-app-icon name="services"/></span>System controls</h2></div>
                    <div class="ac-card-body"><p class="app-note m-0">Reserved for future approved system controls. No operational switches are available in this phase.</p></div>
                </section>
            @endif
        </div>
    </div>
</div>
@endsection
