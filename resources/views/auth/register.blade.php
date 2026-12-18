{{-- Register page (Resident lang). --}}
@extends('layouts.auth')
@section('title', 'Resident registration')
@section('shell-class', 'auth-shell-register')
@section('brand-title', 'Register once, then request documents online.')
@section('heading', 'Create your resident account')
@section('subtitle', 'For residents of Barangay Calayo, Nasugbu, Batangas.')

@section('form')
@if($errors->any())
    <div class="au-alert au-alert-danger" role="alert" data-registration-errors><span>Please correct the highlighted fields to create your account.</span></div>
@endif

<div class="au-note" data-register-notice>
    <x-app-icon name="users"/>
    <div>
        <p class="mb-1"><strong>Before you register</strong></p>
        <ul class="mb-0 ps-3">
            <li>Verify your email within {{ \App\Models\User::UNVERIFIED_RETENTION_DAYS }} days, or the account is removed.</li>
            <li>The barangay office must approve your residency before you can submit requests.</li>
            <li>Use your name and address as shown on your documents.</li>
        </ul>
    </div>
</div>

<form method="POST" action="{{ route('register.store') }}" class="au-form" data-auth-form data-registration>
    @csrf
    <fieldset class="au-fieldset">
        <legend>Account</legend>
        @if($errors->any())
            <p class="form-text">For your security, enter your password again in both password fields.</p>
        @endif
        <div class="au-grid">
            <div class="au-span-2"><x-form-field name="email" label="Email" type="email" autocomplete="email" maxlength="255" /></div>
            <x-form-field name="password" label="Password" type="password" autocomplete="new-password"
                minlength="8" maxlength="72" hint="At least 8 characters, including letters and numbers." />
            <x-form-field name="password_confirmation" label="Confirm Password" type="password"
                autocomplete="new-password" minlength="8" maxlength="72" />
        </div>
    </fieldset>

    @include('partials.resident-identity-fields', ['identityGrouped' => true])

    <div class="form-check mb-3">
        <input class="form-check-input @error('privacy_consent') is-invalid @enderror" type="checkbox" id="privacy-consent" name="privacy_consent" value="1" required @checked(old('privacy_consent')) @error('privacy_consent') aria-invalid="true" aria-describedby="privacy-consent-error" @enderror>
        <label class="form-check-label" for="privacy-consent">I have read and agree to the <a class="au-link" href="{{ route('privacy') }}" target="_blank" rel="noopener">Privacy Notice</a>.</label>
        @error('privacy_consent')<div id="privacy-consent-error" class="invalid-feedback d-block">{{ $message }}</div>@enderror
    </div>

    <button type="submit" class="btn btn-primary btn-lg w-100 au-submit" data-submit-label="Creating account…">Create Resident Account</button>
</form>

<p class="au-switch">Already registered? <a class="au-link" href="{{ route('login') }}">Sign in instead</a></p>
@endsection
