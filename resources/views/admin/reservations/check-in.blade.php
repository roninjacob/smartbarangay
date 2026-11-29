@if (session('checkin_recorded'))
    <div data-iot-sound="checkin" data-audio-scope="{{ auth()->id() }}" hidden></div>
@endif
<section class="card dashboard-panel rv-section" aria-labelledby="checkin-heading">
    <div class="dashboard-panel-heading"><h2 id="checkin-heading"><span class="panel-icon is-teal" aria-hidden="true"><x-app-icon name="qr"/></span>Resident Check-In</h2></div>
    <div class="rv-section-body">
    @if($checkin)
        <p class="mb-2"><span class="reservation-status tone-approved"><span aria-hidden="true"></span>Checked In</span> <span class="app-note">Already checked in</span></p>
        <dl class="rv-facts">
            <div><dt>Arrival</dt><dd>{{ $checkin->verified_at->timezone('Asia/Manila')->format('F j, Y, g:i A') }} · Philippine time</dd></div>
            <div><dt>Recorded by</dt><dd>{{ $checkin->verifier?->name ?? 'Former account' }}</dd></div>
        </dl>
    @elseif($reservation->status !== \App\Enums\ReservationStatus::ReadyForPickup)
        <p class="mb-0 app-note">{{ $reservation->status === \App\Enums\ReservationStatus::Completed ? 'Transaction already completed.' : 'Check-in unavailable. This reservation must be Ready for Pickup.' }}</p>
    @elseif($checkinVerified)
        @if($reservation->hasAppointmentSnapshot() && app(\App\Services\ReservationFollowups::class)->appointmentEnd($reservation)->isPast())
            <div class="alert alert-info">This is a late visit. Confirm that the office is accepting this arrival before recording check-in. A previous missed-appointment review remains in history.</div>
        @elseif($reservation->hasAppointmentSnapshot() && ($appointmentStart = \Carbon\CarbonImmutable::parse($reservation->appointment_date->format('Y-m-d').' '.$reservation->appointment_start_time, 'Asia/Manila'))->isFuture())
            <div class="alert alert-info">This is an early visit. The appointment is on {{ $appointmentStart->format('F j, Y, g:i A') }}. Confirm that the office is accepting this arrival before recording check-in.</div>
        @endif
        <p>QR verified. Confirm that this Resident has physically arrived for this reservation.</p>
        <p class="app-note">Check-in records arrival only. Payment and completion remain separate actions.</p>
        <form method="POST" action="{{ route('admin.reservations.check-in.store', $reservation) }}" data-service-submit>
            @csrf
            <div class="form-check mb-3"><input class="form-check-input" id="confirm-checkin" type="checkbox" name="confirm_checkin" value="1" required><label class="form-check-label" for="confirm-checkin">I confirm this Resident has arrived.</label></div>
            <button class="btn btn-primary w-100" type="submit">Confirm Check-In</button>
        </form>
    @else
        <p class="mb-3">Not checked in. Scan and verify this QR ticket before confirming arrival.</p>
        <a class="btn btn-outline-primary w-100" href="{{ route('admin.qr-verification.index') }}">Scan QR &amp; Check In</a>
    @endif
    </div>
</section>
