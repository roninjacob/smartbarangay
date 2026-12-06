@extends('layouts.authenticated')
@section('dashboard')
<div class="resident-account-details">
    <a href="{{ route('admin.users.index') }}" class="rv-back reservation-details-back"><x-app-icon name="arrow"/>Back to residents</a>
    @if($pendingReview !== null)
        <x-ui.notice class="sb-review-box" severity="action" icon="users" title="Waiting for your review" :heading-level="2"
            :reason="$pendingReview['changed'] ? 'Changed since last approval' : 'New account: this resident has not been reviewed before.'" data-residency-review-box>
            @if($pendingReview['changed'])
                @if($pendingReview['fields'] === [])
                    <p class="sb-notice-reason">No field changes are recorded since the last approval.</p>
                @else
                    <ul class="sb-notice-fields" aria-label="Changed fields">
                        @foreach($pendingReview['fields'] as $label => [$old, $new])
                            <li><strong>{{ $label }}:</strong> {{ $old ?? 'Not provided' }} → {{ $new ?? 'Not provided' }}</li>
                        @endforeach
                    </ul>
                @endif
            @endif
            @if($errors->any())<div class="alert alert-danger mt-3" role="alert">{{ $errors->first() }}</div>@endif
            @include('admin.users.partials.residency-form')
        </x-ui.notice>
    @endif

    <header class="rq-head ra-head tone-{{ $resident->residency_status->tone() }}" data-resident-header>
        <div class="resident-identity">
            <x-resident-avatar :user="$resident" :large="true"/>
            <div class="min-w-0">
                <p class="rq-head-ref">Resident account #{{ $resident->id }}</p>
                <h2 id="resident-name">{{ $resident->name }}</h2>
                <p class="rq-head-meta">{{ $resident->email }} · Registered {{ $resident->created_at->timezone('Asia/Manila')->format('M j, Y') }} · {{ $requestCount }} {{ \Illuminate\Support\Str::plural('request', $requestCount) }}</p>
            </div>
        </div>
        <div class="rq-head-side">
            <x-account-status :active="$resident->is_active"/>
            <span class="reservation-status tone-{{ $resident->residency_status->tone() }}" data-residency-badge>{{ $resident->residency_status->label() }}</span>
        </div>
    </header>

    <div class="rq-grid">
        <div class="rq-main">
            <x-ui.card title="Review Barangay Calayo residency" heading-id="residency-review-heading" class="rq-card" data-reveal>
                <p class="app-note">{{ $resident->residency_status->label() }}. Review the resident's information and supporting evidence through your office procedure.</p>
                <dl class="rv-facts">
                    <div><dt>Birthdate</dt><dd>{{ $resident->profile?->birthdate?->format('F j, Y') ?: 'Not provided' }}</dd></div>
                    @if($resident->hasStructuredName())
                        <div><dt>First name</dt><dd>{{ $resident->first_name }}</dd></div>
                        <div><dt>Middle name</dt><dd>{{ $resident->middle_name ?: 'Not provided' }}</dd></div>
                        <div><dt>Last name</dt><dd>{{ $resident->last_name }}</dd></div>
                        <div><dt>Suffix</dt><dd>{{ $resident->suffix ?: 'Not provided' }}</dd></div>
                    @else
                        <div><dt>Personal information</dt><dd>Legacy full name retained. Resident can complete separate name fields in Profile / Account Settings.</dd></div>
                    @endif
                    <div><dt>Address</dt><dd data-resident-address>{{ $resident->address ?: 'Not provided' }}</dd></div>
                    <div><dt>Sitio</dt><dd data-resident-sitio>{{ $profile->sitio() }}</dd></div>
                    <div><dt>House / unit number</dt><dd>{{ $resident->profile?->house_unit_number ?: 'Not provided' }}</dd></div>
                    <div><dt>Street / landmark</dt><dd>{{ $resident->profile?->address_street ?: 'Not provided' }}</dd></div>
                    @if(! $resident->profile?->sitio_id && $resident->profile?->address_zone_purok)
                        <div><dt>Zone / Purok (typed before sitios)</dt><dd>{{ $resident->profile->address_zone_purok }}</dd></div>
                    @endif
                    <div><dt>Privacy consent</dt><dd>{{ $resident->privacy_consented_at ? $resident->privacy_consented_at->timezone('Asia/Manila')->format('M j, Y g:i A').' PHT' : 'Not recorded (registered before consent was required)' }}</dd></div>
                </dl>
                <div class="mt-3">
                    @if($pendingReview === null)
                        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
                        @include('admin.users.partials.residency-form')
                    @else
                        <p class="app-note mb-0">The decision form is in the "Waiting for your review" box at the top of this page.</p>
                    @endif
                </div>
                <h3 class="rq-subheading">Residency decision history</h3>
                @forelse($residencyReviews as $review)
                    <article class="ra-history"><strong>{{ $review->from_status->label() }} → {{ $review->to_status->label() }}</strong><p class="app-note mb-1">{{ $review->reviewer?->name }} · {{ $review->reviewed_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</p>@if($review->resident_message)<p class="mb-0">{{ $review->resident_message }}</p>@endif</article>
                @empty
                    <p class="app-note">No residency decisions recorded.</p>
                @endforelse
                {{ $residencyReviews->links('pagination.civic') }}
                <h3 class="rq-subheading">Identity and address change history</h3>
                @forelse($residencyChanges as $change)
                    <article class="ra-history">
                        <strong>{{ $change->user?->name }} · {{ $change->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}</strong>
                        <p class="app-note">{{ \App\Enums\ResidencyStatus::from($change->old_values['residency_status'])->label() }} → {{ \App\Enums\ResidencyStatus::from($change->new_values['residency_status'])->label() }}</p>
                        <dl class="rv-facts">
                            @foreach($change->new_values['fields'] as $field => $value)
                                <div><dt>{{ \App\Services\ResidencyProfileChanges::LABELS[$field] }}</dt><dd>{{ $change->old_values['fields'][$field] ?? 'Not provided' }} → {{ $value ?? 'Not provided' }}</dd></div>
                            @endforeach
                        </dl>
                    </article>
                @empty
                    <p class="app-note">No material profile changes recorded.</p>
                @endforelse
                {{ $residencyChanges->links('pagination.civic') }}
            </x-ui.card>

            <x-ui.card title="Requests" heading-id="resident-requests-heading" :subtitle="$requestCount > count($requests) ? 'Latest '.count($requests).' of '.$requestCount : null" class="rq-card" data-reveal>
                @if($requests->isEmpty())
                    <x-ui.empty-state title="No requests yet" icon="document"><p>Requests this resident submits will show up here.</p></x-ui.empty-state>
                @else
                    <ul class="adm-appointments list-unstyled mb-0" data-resident-requests>
                        @foreach($requests as $reservation)
                            <li>
                                <a class="adm-appointment u-lift" href="{{ route('admin.reservations.show', $reservation) }}">
                                    <span class="ra-request-icon" aria-hidden="true"><x-app-icon name="document"/></span>
                                    <span class="adm-appointment-text"><strong>{{ $reservation->service->name }}</strong><span>Request #{{ $reservation->id }} · {{ $reservation->appointment->date->format('M j, Y') }} · {{ $reservation->appointment_time_range }}</span></span>
                                    <span class="adm-appointment-state"><x-ui.status-badge :status="$reservation->status"/></span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.card>
        </div>

        <aside class="rq-side" aria-label="Account details and notices">
            <x-ui.card title="Account" heading-id="resident-account-heading" class="rq-card" data-reveal>
                <dl class="rv-facts">
                    <div><dt>Email</dt><dd>{{ $resident->email }}</dd></div>
                    <div><dt>Contact number</dt><dd>{{ $profile->contact() }}</dd></div>
                    <div><dt>Email verification</dt><dd>{{ $resident->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}@if($resident->hasVerifiedEmail())<span class="resident-account-contact">{{ $resident->email_verified_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }}</span>@endif</dd></div>
                    <div><dt>Registered</dt><dd><time datetime="{{ $resident->created_at->toIso8601String() }}">{{ $resident->created_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }}</time></dd></div>
                </dl>
                <p class="app-note mt-3 mb-0">Registered with SmartBarangay · Barangay Calayo, Nasugbu, Batangas</p>
            </x-ui.card>

            <x-ui.card title="Contact and photo changes" heading-id="resident-notices-heading" subtitle="Informational. These changes need no approval." class="rq-card" data-reveal>
                @forelse($changeNotices as $notice)
                    <x-ui.notice class="is-compact mb-2" severity="info" :icon="$notice->type === \App\Services\AccountNotifications::ADMIN_PHOTO_UPDATED ? 'account' : 'support'" :title="$notice->data['title'] ?? 'Account updated'"
                        :reason="$notice->created_at->timezone('Asia/Manila')->format('M j, Y g:i A')" data-change-notice/>
                @empty
                    <p class="app-note mb-0">No contact or photo changes recorded.</p>
                @endforelse
            </x-ui.card>
        </aside>
    </div>

    <section class="rq-more" aria-labelledby="account-access-heading" data-account-access>
        <header class="rq-more-head">
            <h2 id="account-access-heading"><x-app-icon name="alert"/> Manage account access</h2>
            <p>{{ $resident->is_active ? 'Deactivating prevents this Resident from signing in or continuing to use protected pages. Existing reservations and transaction records remain preserved.' : 'Activating allows this Resident to sign in again. Email verification is still required before accessing protected Resident pages.' }}</p>
        </header>
        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        <form method="POST" action="{{ route('admin.users.status', $resident) }}" class="rq-more-item" data-service-submit>
            @csrf @method('PATCH')
            <input type="hidden" name="expected_is_active" value="{{ (int) $resident->is_active }}">
            <input type="hidden" name="is_active" value="{{ (int) ! $resident->is_active }}">
            <div class="form-check mb-3">
                <input class="form-check-input" type="checkbox" id="confirm-account-access" required>
                <label class="form-check-label" for="confirm-account-access">{{ $resident->is_active ? 'I confirm this Resident should be deactivated.' : 'I confirm this Resident should be activated.' }}</label>
            </div>
            <button type="submit" @class(['btn', 'btn-outline-danger' => $resident->is_active, 'btn-primary' => ! $resident->is_active]) data-saving-label="Updating account…">{{ $resident->is_active ? 'Deactivate Resident' : 'Activate Resident' }}</button>
        </form>
    </section>
</div>
@endsection
