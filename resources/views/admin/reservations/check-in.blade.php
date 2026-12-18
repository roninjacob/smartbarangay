@if (session('checkin_recorded'))
    <div data-iot-sound="checkin" data-audio-scope="{{ auth()->id() }}" hidden></div>
@endif
<x-ui.card icon="calendar" title="Appointment and check-in" heading-id="checkin-heading" class="rq-card" data-reveal>
    <div class="rq-appt">
        <x-app-icon name="calendar"/>
        <b>{{ $reservation->appointment->date->format('l, F j, Y') }}</b>
        <span>{{ $reservation->appointment_time_range }}</span>
    </div>
    @include('reservations.appointment-note')
    @if($pickupPlan = $detail->pickupPlan())
        <p class="rq-plan" data-pickup-plan><x-ui.badge :tone="$pickupPlan['tone']" :icon="$pickupPlan['icon']">{{ $pickupPlan['label'] }}</x-ui.badge>@if($pickupPlan['note'])<span>{{ $pickupPlan['note'] }}</span>@endif</p>
    @endif
    @if($pickupDays !== [])@include('admin.reservations.set-pickup-day')@endif
    <h3 class="rq-subheading">Resident Check-In</h3>
    @if($checkin)
        <p class="mb-2"><x-ui.badge tone="ok" icon="check">Checked In</x-ui.badge> <span class="app-note">Already checked in</span></p>
        <dl class="rv-facts">
            <div><dt>Arrival</dt><dd>{{ $checkin->verified_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }} · Philippine time</dd></div>
            <div><dt>Recorded by</dt><dd>{{ $checkin->verifier?->name ?? 'Former account' }}</dd></div>
        </dl>
        @if($detail->canPrintAtCounter())
            <div class="rq-print is-counter mt-3" data-print-at-counter>
                <span class="rq-print-icon" aria-hidden="true"><x-app-icon name="print"/></span>
                <div class="min-w-0"><strong>Not printed yet</strong><p>Print it, then release.</p></div>
                @include('admin.reservations.print-now')
            </div>
        @elseif($detail->counterPrintLock())
            <p class="rq-lock mt-3"><x-app-icon name="lock"/><span>{{ $detail->counterPrintLock() }}</span></p>
        @endif
    @elseif($reservation->status !== \App\Enums\ReservationStatus::ReadyForPickup)
        <p class="mb-0 app-note">{{ $reservation->status === \App\Enums\ReservationStatus::Completed ? 'Transaction already completed.' : 'Check-in unavailable. This reservation must be Ready for Pickup.' }}</p>
    @elseif($checkinVerified)
        @if($reservation->visit_ends_at?->isPast())
            <div class="alert alert-info">This is a late visit. Confirm that the office is accepting this arrival before recording check-in. A previous missed-appointment review remains in history.</div>
        @elseif($reservation->appointment_starts_at?->isFuture())
            <div class="alert alert-info">This is an early visit. The appointment is on {{ $reservation->appointment_starts_at->format('F j, Y, g:i A') }}. Confirm that the office is accepting this arrival before recording check-in.</div>
        @endif
        <div class="rv-person mb-3"><x-resident-avatar :user="$reservation->user" :initials="true" :large="true"/><div><span class="rv-person-name">{{ $reservation->submitted_name }}</span>@if($reservation->renamed_to)<span class="reservation-reference">Now: {{ $reservation->renamed_to }}</span>@endif</div></div>
        <p class="alert alert-warning" data-id-check><strong>Check a valid ID before releasing.</strong></p>
        <p>QR verified. Confirm that this Resident has physically arrived for this reservation.</p>
        <p class="app-note">Check-in records arrival only. Payment and completion remain separate actions.</p>
        <form method="POST" action="{{ route('admin.reservations.check-in.store', $reservation) }}">
            @csrf
            <div class="form-check mb-3"><input class="form-check-input" id="confirm-checkin" type="checkbox" name="confirm_checkin" value="1" required><label class="form-check-label" for="confirm-checkin">I confirm this Resident has arrived.</label></div>
            <button class="btn btn-primary w-100" type="submit">Confirm Check-in</button>
        </form>
    @else
        <p class="mb-3">Not checked in. Scan and verify this QR ticket before confirming arrival.</p>
        <a class="btn btn-secondary w-100" href="{{ route('admin.qr-verification.index') }}">Scan QR &amp; Check In</a>
    @endif
</x-ui.card>
