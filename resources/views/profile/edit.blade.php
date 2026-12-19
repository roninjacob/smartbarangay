{{-- Profile page (Admin at Resident). --}}
@extends('layouts.authenticated')
@section('dashboard')
{{--
    Profile: header card, tapos cards na may kanya-kanyang save (photo, personal information, address, contact
    number, email, at demographics para sa residents). Data: ProfilePresenter ($profile).
--}}
@php($header = $profile->header())
@php($hasPicture = (bool) $user->ownedProfilePicturePath())
<section class="pf-hero scene-sky" aria-labelledby="profile-name-heading" data-ambient data-reveal>
    <div class="pf-hero-avatar">
        <span class="pf-avatar" aria-hidden="true">
            @if($hasPicture)<img src="{{ route($profileRoutePrefix.'.picture') }}" alt="" width="104" height="104">@else{{ $header['initial'] }}@endif
        </span>
        <a class="pf-avatar-edit" href="#profile-photo" aria-label="Change photo"><x-app-icon name="upload"/></a>
    </div>
    <div class="pf-hero-text">
        <h2 id="profile-name-heading">{{ $header['name'] }}</h2>
        <div class="pf-hero-badges">
            <x-ui.badge tone="info" :icon="$profile->isResident() ? 'users' : 'lock'">{{ $header['role'] }}</x-ui.badge>
            @if($header['residency'])<x-ui.badge :tone="$header['residency']['tone']" :icon="$header['residency']['icon']">{{ $header['residency']['label'] }}</x-ui.badge>@endif
        </div>
        <ul class="pf-hero-meta">
            <li><x-app-icon name="mail"/><span>{{ $header['email'] }}</span></li>
            <li><x-app-icon name="phone"/><span>{{ $header['contact'] ?? 'No contact number yet' }}</span></li>
            @if($profile->isResident())<li><x-app-icon name="pin"/><span>{{ $header['sitio'] ?? 'No sitio yet' }}</span></li>@endif
        </ul>
    </div>
    <x-ui.illustration name="greeting" class="pf-hero-art"/>
</section>

@if($profile->isResident())
    @include('messages.new-notice')
    @include('partials.residency-status', ['resident' => $user])
    @if($resubmit)@include('profile.residency-resubmit')@endif
    @include('partials.sitio-missing-note', ['resident' => $user])
@endif
@if($errors->any() && ! $errors->hasAny(['note', 'body']))
    <div data-profile-errors class="pf-alert" role="alert">
        <span class="pf-alert-icon" aria-hidden="true"><x-app-icon name="alert"/></span>
        <div><strong>Your profile was not saved.</strong><ul>@foreach($errors->getMessages() as $key => $messages)@foreach($messages as $error)<li data-error-for="{{ $key }}">{{ $error }}</li>@endforeach @endforeach</ul></div>
    </div>
@endif
@if($resumeReservation)
    <div class="rv-callout tone-approved mb-4"><span class="rv-callout-icon" aria-hidden="true"><x-app-icon name="arrow"/></span><div><strong>Continue your document request</strong><p>Save your profile changes, then return to review the information for your selected service.</p><a class="btn btn-primary btn-sm" href="{{ route('resident.reservations.requirements') }}">Return to your request</a></div></div>
@endif

<nav class="pf-jump" aria-label="Profile sections">
    <a href="#profile-photo"><x-app-icon name="account"/>Photo</a>
    <a href="#profile-details"><x-app-icon name="edit"/>Details</a>
    <a href="#email-heading"><x-app-icon name="mail"/>Email</a>
    <a href="#password-heading"><x-app-icon name="lock"/>Password</a>
    @if($profile->isResident())
        <a href="#email-preferences-heading"><x-app-icon name="bell"/>Preferences</a>
        <a href="#demographic-heading"><x-app-icon name="users"/>Demographics</a>
        <a href="#messages-heading"><x-app-icon name="chat"/>Messages</a>
    @endif
</nav>
<div class="pf-layout">
    <x-ui.card class="pf-photo" id="profile-photo" icon="account" title="Profile photo" heading-id="picture-heading" subtitle="Optional. You can use your account without one." data-reveal>
        <form method="POST" action="{{ route($profileRoutePrefix.'.picture.update') }}" enctype="multipart/form-data" data-profile-picture-form>
            @csrf
            <div class="pf-photo-stage">
                @if($hasPicture)
                    <img src="{{ route($profileRoutePrefix.'.picture') }}" class="pf-photo-img" alt="Your current profile picture" width="152" height="152" data-profile-image>
                @else
                    <span class="pf-photo-img pf-photo-empty" role="img" aria-label="Default avatar" data-profile-placeholder>{{ $header['initial'] }}</span>
                @endif
                <img class="pf-photo-img" alt="Preview of the selected picture" width="152" height="152" hidden data-profile-preview>
            </div>
            <input type="file" id="profile_picture" name="profile_picture" class="pf-file @error('profile_picture') is-invalid @enderror" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" required aria-describedby="picture-help picture-feedback @error('profile_picture') picture-error @enderror" @error('profile_picture') aria-invalid="true" @enderror>
            <label for="profile_picture" class="pf-drop">
                <x-app-icon name="upload"/>
                <span><b>Choose a picture</b><small id="picture-help">JPG, JPEG, PNG or WebP. Up to 2 MB and 4096 × 4096 pixels.</small></span>
            </label>
            @error('profile_picture')<div id="picture-error" class="invalid-feedback d-block">{{ $message }}</div>@enderror
            <p id="picture-feedback" class="form-text mb-0" aria-live="polite" data-picture-feedback></p>
            <button type="submit" class="btn btn-primary w-100 mt-3" data-saving-label="Uploading…"><x-app-icon name="upload"/>{{ $hasPicture ? 'Replace picture' : 'Upload picture' }}</button>
        </form>
        @if($hasPicture)
            <form method="POST" action="{{ route($profileRoutePrefix.'.picture.destroy') }}" class="mt-2" data-confirm="Remove your profile picture?" data-confirm-detail="Your account will show your initial instead. You can upload a new picture at any time." data-confirm-action="Remove picture">
                @csrf @method('DELETE')
                <button type="submit" class="btn btn-ghost pf-remove w-100"><x-app-icon name="trash"/>Remove picture</button>
            </form>
        @endif
    </x-ui.card>

    <div class="pf-stack" id="profile-details">
        @if($profile->isResident())
            <div class="pf-note" role="note">
                <span class="pf-note-icon" aria-hidden="true"><x-app-icon name="account"/></span>
                <div>
                    <strong>Your profile supports your document requests.</strong>
                    <p>Changing your name, birthdate or address information requires another residency review before you can submit new requests.</p>
                    <p>You can complete this information gradually. Only the profile fields required by your selected document must be filled before continuing that request. Emergency contacts are optional and stay private.</p>
                </div>
            </div>
        @endif
        @if($profile->showsResetNote())
            <div class="pf-note is-warn" id="residency-reset-note" data-residency-reset-note>
                <span class="pf-note-icon" aria-hidden="true"><x-app-icon name="alert"/></span>
                <p><strong>Before you save:</strong> Changing your name, birthdate or address sends your residency back for review. You cannot submit new requests until the office approves it again.</p>
            </div>
        @endif

        @if($profile->combined())
            <x-ui.card icon="account" title="Personal information and address" heading-id="address-heading" subtitle="Enter your separate name and address fields.">
                <form method="POST" action="{{ route($profileRoutePrefix.'.update') }}" data-profile-identity>
                    @csrf @method('PUT')
                    <div class="pf-note"><span class="pf-note-icon" aria-hidden="true"><x-app-icon name="info"/></span><div><strong>Complete your personal information</strong><p>Your existing name is {{ $user->name }}. Your recorded address is {{ $user->address ?: 'Not provided' }}. Enter the separate name and address fields below when you are ready. Saving identity or address changes requires Admin review.</p></div></div>
                    @include('partials.resident-identity-fields', ['identityUser' => $user, 'identityProfile' => $residentProfile, 'flaggedFields' => $profile->flaggedFields()])
                    <div class="pf-actions"><button type="submit" class="btn btn-primary" data-saving-label="Saving…"><x-app-icon name="check"/>Save changes</button></div>
                </form>
            </x-ui.card>
        @else
            @foreach($profile->sections() as $section)
                <x-ui.card :icon="$section['icon']" :class="'pf-section is-'.$section['key']" :title="$section['title']" :heading-id="$section['key'].'-heading'" :subtitle="$section['description']" data-reveal>
                    <form method="POST" action="{{ route($profileRoutePrefix.'.update') }}" data-profile-section="{{ $section['key'] }}">
                        @csrf @method('PUT')
                        @foreach($section['hidden'] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
                        <div class="pf-fields">
                            @foreach($section['fields'] as $field)
                                @php($value = old($field['name'], $field['value']))
                                <div @class(['pf-field', 'is-flagged' => $field['flagged'], 'is-wide' => in_array($field['type'], ['textarea', 'tel'], true) && count($section['fields']) === 1])>
                                    <label for="{{ $field['name'] }}" class="form-label">{{ $field['label'] }}@unless($field['required'])<span class="pf-optional"> (optional)</span>@endunless</label>
                                    @if($field['type'] === 'select')
                                        <select id="{{ $field['name'] }}" name="{{ $field['name'] }}" @class(['form-select', 'is-invalid' => $errors->has($field['name'])]) @required($field['required']) data-sitio-select @error($field['name']) aria-invalid="true" aria-describedby="{{ $field['name'] }}-error" @enderror>
                                            <option value="">Choose your sitio</option>
                                            @foreach($profile->sitioOptions() as $option)
                                                <option value="{{ $option['value'] }}" @selected((string) $value === $option['value'])>{{ $option['label'] }}</option>
                                            @endforeach
                                        </select>
                                    @elseif($field['type'] === 'textarea')
                                        <textarea id="{{ $field['name'] }}" name="{{ $field['name'] }}" @class(['form-control', 'is-invalid' => $errors->has($field['name'])]) rows="3" maxlength="{{ $field['length'] }}" autocomplete="{{ $field['autocomplete'] }}" @error($field['name']) aria-invalid="true" aria-describedby="{{ $field['name'] }}-error" @enderror>{{ is_string($value) ? $value : '' }}</textarea>
                                    @else
                                        <input id="{{ $field['name'] }}" name="{{ $field['name'] }}" type="{{ $field['type'] }}" value="{{ is_string($value) ? $value : '' }}" @class(['form-control', 'is-invalid' => $errors->has($field['name'])])
                                            @required($field['required']) @if($field['length']) maxlength="{{ $field['length'] }}" @endif @if($field['autocomplete']) autocomplete="{{ $field['autocomplete'] }}" @endif
                                            @if($field['type'] === 'date') max="{{ $profile->today() }}" @endif @error($field['name']) aria-invalid="true" aria-describedby="{{ $field['name'] }}-error" @enderror>
                                    @endif
                                    @error($field['name'])<div class="invalid-feedback" id="{{ $field['name'] }}-error">{{ $message }}</div>@enderror
                                    @if($field['flagged'])<p class="pf-flag" data-correction-field="{{ $field['name'] }}"><x-app-icon name="alert"/>The office asked you to correct this.</p>@endif
                                    @if($field['hint'])<p class="form-text mb-0" data-street-duplicates-sitio>{{ $field['hint'] }}</p>@endif
                                </div>
                            @endforeach
                        </div>
                        @if($section['key'] === 'address' && $profile->isResident())<p class="pf-fixed"><x-app-icon name="globe"/><span><strong>Barangay Calayo, Nasugbu, Batangas</strong> is fixed for SmartBarangay.</span></p>@endif
                        <div class="pf-actions"><button type="submit" class="btn btn-primary" data-saving-label="Saving…"><x-app-icon name="check"/>{{ $section['save'] }}</button></div>
                    </form>
                </x-ui.card>
            @endforeach
        @endif

        <x-ui.card class="pf-section is-email" icon="mail" title="Email address" heading-id="email-heading" subtitle="Used to sign in and to receive notices." data-reveal>
            <div class="pf-email">
                <span class="pf-email-value">{{ $user->email }}</span>
                <x-ui.badge tone="ok" icon="check">Verified</x-ui.badge>
            </div>
            <p class="form-text mb-0">Email changes are unavailable here.</p>
        </x-ui.card>

        @include('profile.password')

        @if($profile->isResident())
            @include('profile.email-preferences')
            @include('profile.demographics')
            @include('messages.thread')
        @endif
    </div>
</div>
@endsection
