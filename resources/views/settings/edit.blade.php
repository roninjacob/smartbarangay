{{-- Settings page (Admin at Resident). --}}
@extends('layouts.authenticated')

@section('dashboard')
{{--
    Settings: Appearance na may live preview, About SmartBarangay, at para kay Admin ang Barangay officials
    card at System controls. Kanya-kanyang save ang bawat card; toast ang resulta.
--}}
<x-ui.page-hero heading-id="settings-heading" eyebrow="Settings" icon="gear" title="Day or night, your choice" text="Your appearance preference follows your account when you sign in again." art="greeting"/>
<div class="sg-layout">
    <x-ui.card class="sg-card sg-appearance" icon="moon" title="Appearance" heading-id="appearance-heading" subtitle="Choose a light or dark interface. Document previews and printed certificates keep their original appearance.">
        @if($errors->any())
            <div class="pf-alert" role="alert"><span class="pf-alert-icon" aria-hidden="true"><x-app-icon name="alert"/></span><div><strong>Your preference was not saved.</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
        @endif
        <form method="POST" action="{{ $settingsUrl }}" autocomplete="off" data-preferences-form data-unsaved="Appearance" data-draft="appearance">
            @csrf
            @method('PUT')
            <fieldset class="m-0 p-0 border-0">
                <legend class="visually-hidden">Interface theme</legend>
                <div class="rv-options sg-theme-options">
                    <x-ui.option-card name="theme_preference" value="light" id="light-mode" :checked="$savedTheme !== 'dark'" describedby="theme-help">
                        <span class="sg-theme-preview is-light" aria-hidden="true"><i></i><i></i><i></i></span>
                        <span class="rv-option-title">Light mode</span>
                        <span class="rv-option-text">Bright surfaces for daytime use.</span>
                    </x-ui.option-card>
                    <x-ui.option-card name="theme_preference" value="dark" id="dark-mode" :checked="$savedTheme === 'dark'" describedby="theme-help">
                        <span class="sg-theme-preview is-dark" aria-hidden="true"><i></i><i></i><i></i></span>
                        <span class="rv-option-title">Dark mode</span>
                        <span class="rv-option-text">Navy surfaces that are easier at night.</span>
                    </x-ui.option-card>
                </div>
            </fieldset>
            <p class="form-text" id="theme-help">Preview the appearance here, then save to apply it to your account.</p>
            <div class="pf-actions">
                <p class="sg-feedback" role="status" aria-live="polite" data-theme-feedback>Saved appearance: {{ ucfirst($savedTheme) }}.</p>
                <button type="submit" class="btn btn-primary"><x-app-icon name="check"/>Save appearance</button>
            </div>
        </form>
    </x-ui.card>

    <div class="sg-stack">
        <x-ui.card class="sg-card sg-about" icon="info" title="About SmartBarangay" heading-id="about-settings-heading" subtitle="A web-based barangay document reservation system for Barangay Calayo, Nasugbu, Batangas.">
            <dl class="sg-about">
                <div><dt>What you can do</dt><dd>Request document services, follow reservation updates, and present your QR ticket for authorized verification.</dd></div>
                <div><dt>Account roles</dt><dd>Resident and Admin</dd></div>
            </dl>
            <a class="btn btn-secondary" href="{{ route('home') }}"><x-app-icon name="globe"/>Visit public website</a>
        </x-ui.card>

        @if($officials !== null)
            <x-ui.card class="sg-card" id="barangay-officials" icon="users" title="Barangay officials" heading-id="officials-heading" subtitle="Certificates print these names wherever a template uses the Punong Barangay or Barangay Secretary field. Finalized certificates keep the names they were printed with.">
                <form method="POST" action="{{ route('admin.settings.officials.update') }}" autocomplete="off" data-unsaved="Barangay officials" data-draft="officials">
                    @csrf
                    @method('PUT')
                    <div class="pf-fields">
                        @foreach(['punong_barangay_name' => 'Punong Barangay full name', 'barangay_secretary_name' => 'Barangay Secretary full name'] as $field => $label)
                            <div class="pf-field">
                                <label class="form-label" for="{{ $field }}">{{ $label }}<span class="ui-field-required" aria-hidden="true"> *</span></label>
                                <input id="{{ $field }}" name="{{ $field }}" type="text" maxlength="120" required autocomplete="off" @class(['form-control', 'is-invalid' => $errors->officials->has($field)]) value="{{ old($field, $officials[$field]) }}" @if($errors->officials->has($field)) aria-invalid="true" aria-describedby="{{ $field }}-error" @endif>
                                @if($errors->officials->has($field))<p class="invalid-feedback d-block" id="{{ $field }}-error">{{ $errors->officials->first($field) }}</p>@endif
                            </div>
                        @endforeach
                    </div>
                    <div class="pf-actions">
                        <p class="sg-feedback">Required before finalizing a certificate that prints these names.</p>
                        <button type="submit" class="btn btn-primary"><x-app-icon name="check"/>Save officials</button>
                    </div>
                </form>
            </x-ui.card>
        @endif

        @if($isAdmin)
            <x-ui.card class="sg-card" icon="chip" title="System controls" heading-id="system-controls-heading">
                <div class="sg-empty"><x-app-icon name="lock"/><p>Reserved for future approved system controls. No operational switches are available in this phase.</p></div>
            </x-ui.card>
        @endif
    </div>
</div>
@endsection
