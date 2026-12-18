{{-- Resident account page ni admin: profile, residency review, requests at access. --}}
@extends('layouts.authenticated')
@section('breadcrumbs')<li><a href="{{ route('admin.users.index') }}">Residents</a></li>@endsection
@section('dashboard')
<div class="ra-page">
    <a href="{{ route('admin.users.index') }}" class="rv-back"><x-app-icon name="chevron-left"/>Back to residents</a>
    @include('messages.new-notice')
    @if($residency->isWaiting())
        <x-ui.notice class="sb-review-box" severity="action" icon="users" title="Waiting for your review" :heading-level="2" :reason="$residency->reasonText()" data-residency-review-box>
            <div><x-ui.badge tone="pending" :icon="$residency->reason()->icon()" data-pending-reason="{{ $residency->reason()->value }}">{{ $residency->reason()->label() }}</x-ui.badge></div>
            @include('admin.users.partials.residency-changes')
            @include('admin.users.partials.residency-error')
            @include('admin.users.partials.residency-form')
        </x-ui.notice>
    @endif

    {{-- Header card: sino ito, paano makokontak, at bawat status bilang badge na may salita at icon. --}}
    <header class="ra-head scene-sky" data-resident-header data-ambient data-reveal>
        <x-ui.sky-light class="rp-hero-sky"/>
        <x-resident-avatar :user="$resident" :large="true"/>
        <div class="ra-head-text">
            <p class="ra-eyebrow">Resident · Account #{{ $resident->id }}</p>
            <h2 id="resident-name">{{ $resident->name }}</h2>
            <p class="ra-head-meta">
                <span><x-app-icon name="mail"/>{{ $resident->email }}</span>
                <span><x-app-icon name="phone"/>{{ $profile->contact() }}</span>
                <span><x-app-icon name="pin"/>{{ $profile->sitio() }}</span>
                <span><x-app-icon name="document"/>{{ $requestCount }} {{ \Illuminate\Support\Str::plural('request', $requestCount) }}</span>
            </p>
            <div class="ra-head-badges">
                <x-account-status :active="$resident->is_active"/>
                <x-ui.badge :tone="$resident->hasVerifiedEmail() ? 'completed' : 'pending'" :icon="$resident->hasVerifiedEmail() ? 'check' : 'alert'">{{ $resident->hasVerifiedEmail() ? 'Email verified' : 'Email not verified' }}</x-ui.badge>
                <x-ui.badge :tone="$resident->residency_status->tone()" :icon="$resident->residency_status->icon()" data-residency-badge>{{ $resident->residency_status->label() }}</x-ui.badge>
            </div>
        </div>
        {{-- Laging ang kasalukuyang residency status, anuman ang ipinapakita ng history sa ibaba. --}}
        <div class="ra-current tone-{{ $residency->current()['status']->tone() }}" data-current-residency="{{ $residency->current()['status']->value }}">
            <span class="ra-current-icon" aria-hidden="true"><x-app-icon :name="$residency->current()['status']->icon()"/></span>
            <p><small>Current residency status</small><strong>{{ $residency->current()['status']->label() }}</strong><span>{{ $residency->current()['text'] }}</span>@if($residency->current()['meta'])<span class="ra-current-meta">{{ $residency->current()['meta'] }}</span>@endif</p>
        </div>
    </header>

    <div class="rq-grid">
        <div class="rq-main">
            <x-ui.card icon="account" title="Profile and residency" heading-id="residency-review-heading" class="rq-card" data-reveal>
                <p class="app-note">{{ $resident->residency_status->label() }}. Review the resident's information and supporting evidence through your office procedure.</p>
                <dl class="rv-facts is-tiles">
                    @if($resident->hasStructuredName())
                        <div><x-app-icon name="account"/><dt>First name</dt><dd @class(['is-blank' => blank($resident->first_name)])>{{ $resident->first_name ?: 'Not provided' }}</dd></div>
                        <div><x-app-icon name="account"/><dt>Middle name</dt><dd @class(['is-blank' => blank($resident->middle_name)])>{{ $resident->middle_name ?: 'Not provided' }}</dd></div>
                        <div><x-app-icon name="account"/><dt>Last name</dt><dd @class(['is-blank' => blank($resident->last_name)])>{{ $resident->last_name ?: 'Not provided' }}</dd></div>
                        <div><x-app-icon name="account"/><dt>Suffix</dt><dd @class(['is-blank' => blank($resident->suffix)])>{{ $resident->suffix ?: 'Not provided' }}</dd></div>
                    @else
                        <div class="is-wide"><x-app-icon name="account"/><dt>Personal information</dt><dd>Legacy full name retained. Resident can complete separate name fields in Profile / Account Settings.</dd></div>
                    @endif
                    <div class="is-wide"><x-app-icon name="pin"/><dt>Address</dt><dd @class(['is-blank' => blank($resident->address)]) data-resident-address>{{ $resident->address ?: 'Not provided' }}</dd></div>
                    <div><x-app-icon name="pin"/><dt>Sitio</dt><dd data-resident-sitio>{{ $profile->sitio() }}</dd></div>
                    <div><x-app-icon name="dashboard"/><dt>House / unit number</dt><dd @class(['is-blank' => blank($resident->profile?->house_unit_number)])>{{ $resident->profile?->house_unit_number ?: 'Not provided' }}</dd></div>
                    <div><x-app-icon name="pin"/><dt>Street / landmark</dt><dd @class(['is-blank' => blank($resident->profile?->address_street)])>{{ $resident->profile?->address_street ?: 'Not provided' }}</dd></div>
                    <div><x-app-icon name="calendar"/><dt>Birthdate</dt><dd @class(['is-blank' => blank($resident->profile?->birthdate?->format('F j, Y'))])>{{ $resident->profile?->birthdate?->format('F j, Y') ?: 'Not provided' }}</dd></div>
                    @if(! $resident->profile?->sitio_id && $resident->profile?->address_zone_purok)
                        <div class="is-wide"><x-app-icon name="pin"/><dt>Zone / Purok (typed before sitios)</dt><dd>{{ $resident->profile->address_zone_purok }}</dd></div>
                    @endif
                    <div class="is-wide"><x-app-icon name="lock"/><dt>Privacy consent</dt><dd>{{ $resident->privacy_consented_at ? $resident->privacy_consented_at->timezone('Asia/Manila')->format('M j, Y g:i A').' PHT' : 'Not recorded (registered before consent was required)' }}</dd></div>
                </dl>
                <div class="mt-3">
                    @if(! $residency->isWaiting())
                        @include('admin.users.partials.residency-changes')
                        @include('admin.users.partials.residency-error')
                        @include('admin.users.partials.residency-form')
                    @else
                        <p class="app-note mb-0">The decision form is in the "Waiting for your review" box at the top of this page.</p>
                    @endif
                </div>
            </x-ui.card>

            <x-ui.card icon="history" title="Residency decision history" heading-id="residency-history-heading" subtitle="Newest first · Philippine time" class="rq-card" data-reveal>
                @if($residencyReviews->isEmpty())
                    <x-ui.nothing icon="history">No residency decisions recorded.</x-ui.nothing>
                @else
                    <ol class="rv-timeline" aria-label="Residency decision history">
                        @foreach($residencyReviews as $review)
                            <x-ui.timeline-item :title="$review->to_status->label()" :icon="$review->to_status->icon()" :tone="$review->to_status->tone()" :index="$loop->index"
                                :current="$loop->first && $residencyReviews->onFirstPage()" :current-label="$residency->newestLabel()"
                                :time="$review->reviewed_at->timezone('Asia/Manila')->format('M j, Y g:i A')" :datetime="$review->reviewed_at->toIso8601String()">
                                <p class="rv-timeline-meta">From {{ $review->from_status->label() }} · {{ $review->reviewer?->name ?? 'Former account' }}</p>
                                @if($review->correctionFields() !== [])<p class="rv-timeline-meta">Asked to correct: {{ implode(', ', array_map(fn ($field) => $field->label(), $review->correctionFields())) }}</p>@endif
                                @if($review->resident_message)<p>{{ $review->resident_message }}</p>@endif
                            </x-ui.timeline-item>
                        @endforeach
                    </ol>
                    {{ $residencyReviews->links('pagination.civic') }}
                @endif
            </x-ui.card>

            <x-ui.card icon="edit" title="Identity and address change history" heading-id="residency-changes-heading" subtitle="Changes the resident made to their reviewed details, newest first" class="rq-card" data-reveal>
                @if($residencyChanges->isEmpty())
                    <x-ui.nothing icon="history">No material profile changes recorded.</x-ui.nothing>
                @else
                    <ol class="rv-timeline" aria-label="Identity and address change history">
                        @foreach($residencyChanges as $change)
                            <x-ui.timeline-item :title="$change->user?->name ?? 'Former account'" icon="edit" tone="approved" :index="$loop->index"
                                :current="$loop->first && $residencyChanges->onFirstPage()" current-label="Latest"
                                :time="$change->created_at->timezone('Asia/Manila')->format('M j, Y g:i A')" :datetime="$change->created_at->toIso8601String()">
                                @if($change->old_values['residency_status'] !== $change->new_values['residency_status'])<p class="rv-timeline-meta">{{ \App\Enums\ResidencyStatus::from($change->old_values['residency_status'])->label() }} → {{ \App\Enums\ResidencyStatus::from($change->new_values['residency_status'])->label() }}</p>@endif
                                <dl class="rv-facts">
                                    @foreach($change->new_values['fields'] as $field => $value)
                                        <div><dt>{{ \App\Services\ResidencyProfileChanges::LABELS[$field] }}</dt><dd>{{ $change->old_values['fields'][$field] ?? 'Not provided' }} → {{ $value ?? 'Not provided' }}</dd></div>
                                    @endforeach
                                </dl>
                            </x-ui.timeline-item>
                        @endforeach
                    </ol>
                    {{ $residencyChanges->links('pagination.civic') }}
                @endif
            </x-ui.card>

            @include('messages.thread')
        </div>

        <aside class="rq-side" aria-label="Requests, account details and notices">
            <x-ui.card icon="document" title="Requests" heading-id="resident-requests-heading" :subtitle="$requestCount > count($requests) ? 'Latest '.count($requests).' of '.$requestCount : null" class="rq-card" data-reveal>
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

            @include('admin.users.partials.pickups')

            <x-ui.card icon="lock" title="Account" heading-id="resident-account-heading" class="rq-card" data-reveal>
                <dl class="rv-facts">
                    <div><dt>Email</dt><dd>{{ $resident->email }}</dd></div>
                    <div><dt>Contact number</dt><dd>{{ $profile->contact() }}</dd></div>
                    <div><dt>Email verification</dt><dd>{{ $resident->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}@if($resident->hasVerifiedEmail())<span class="resident-account-contact">{{ $resident->email_verified_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }}</span>@endif</dd></div>
                    <div><dt>Registered</dt><dd><time datetime="{{ $resident->created_at->toIso8601String() }}">{{ $resident->created_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }}</time></dd></div>
                </dl>
                <p class="app-note mt-3 mb-0">Registered with SmartBarangay · Barangay Calayo, Nasugbu, Batangas</p>
            </x-ui.card>

            <x-ui.card icon="bell" title="Contact and photo changes" heading-id="resident-notices-heading" subtitle="Informational. These changes need no approval." class="rq-card" data-reveal>
                @forelse($changeNotices as $notice)
                    <x-ui.notice class="is-compact mb-2" severity="info" :icon="$notice->type === \App\Services\AccountNotifications::ADMIN_PHOTO_UPDATED ? 'account' : 'support'" :title="$notice->data['title'] ?? 'Account updated'"
                        :reason="$notice->created_at->timezone('Asia/Manila')->format('M j, Y g:i A')" data-change-notice/>
                @empty
                    <x-ui.nothing icon="history">No contact or photo changes recorded.</x-ui.nothing>
                @endforelse
            </x-ui.card>

            {{--
                Account access: isang maliit na button; ipinapaliwanag muna ng shared confirm dialog.
                Chine-check pa rin ng server ang inaasahang state, kaya hindi mada-dalawang beses ng lumang
                page ang pagpalit.
            --}}
            <section @class(['ui-card rq-card ra-access', 'is-danger' => $resident->is_active]) aria-labelledby="account-access-heading" data-account-access>
                <h3 id="account-access-heading" class="ui-card-title"><x-app-icon :name="$resident->is_active ? 'alert' : 'check-circle'"/>Account access</h3>
                <p class="app-note">{{ $resident->is_active ? 'Deactivating prevents this Resident from signing in or continuing to use protected pages. Existing reservations and transaction records remain preserved.' : 'Activating allows this Resident to sign in again. Email verification is still required before accessing protected Resident pages.' }}</p>
                @if($errors->hasAny(['is_active', 'expected_is_active']))<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
                <form method="POST" action="{{ route('admin.users.status', $resident) }}"
                    data-confirm="{{ $resident->is_active ? 'Deactivate '.$resident->name.'?' : 'Activate '.$resident->name.'?' }}"
                    data-confirm-detail="{{ $resident->is_active ? 'I confirm this Resident should be deactivated. They cannot sign in until an admin activates the account again; their requests and records stay.' : 'I confirm this Resident should be activated. They can sign in again; email verification is still required.' }}"
                    data-confirm-action="{{ $resident->is_active ? 'Deactivate account' : 'Activate account' }}" @unless($resident->is_active) data-confirm-tone="primary" @endunless>
                    @csrf @method('PATCH')
                    <input type="hidden" name="expected_is_active" value="{{ (int) $resident->is_active }}">
                    <input type="hidden" name="is_active" value="{{ (int) ! $resident->is_active }}">
                    <button type="submit" @class(['btn btn-sm', 'btn-danger' => $resident->is_active, 'btn-primary' => ! $resident->is_active]) data-saving-label="Updating account…">{{ $resident->is_active ? 'Deactivate account' : 'Activate account' }}</button>
                </form>
            </section>
        </aside>
    </div>

</div>
@endsection
