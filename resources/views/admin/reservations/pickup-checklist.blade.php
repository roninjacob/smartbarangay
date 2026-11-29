{{--
    Pickup checklist (Ready for Pickup only). Display only: every state comes from the same server rules
    (CheckInReservations, ReservationPayments, finalizeBlock/printBlock, completion rules), and every enabled
    button only leads to the existing form that the server re-checks.
--}}
@php
    $friendly = fn (?string $reason) => match ($reason) {
        \App\Services\GeneratedReservationDocuments::CHECKIN_REQUIRED, \App\Http\Controllers\Admin\ReservationController::COMPLETION_CHECKIN_REQUIRED => 'Check in the resident first.',
        'Payment must be recorded before this paid reservation can be completed.' => 'Record the payment first.',
        default => $reason,
    };
    $at = fn ($time) => $time?->timezone('Asia/Manila')->format('M j, Y, g:i A');
    $checkedIn = (bool) $checkin;
    $fee = \App\Support\ServiceFee::format($reservation->fee_snapshot);
    $paymentFree = in_array($paymentStatus, [\App\Enums\PaymentStatus::NoPaymentRequired, \App\Enums\PaymentStatus::FeeNotRecorded], true);
    $document = $reservation->document;

    $steps = [];
    // 1. Scan QR & check in
    $steps[] = $checkedIn
        ? ['title' => 'Scan QR & check in', 'state' => 'done', 'note' => 'Checked in '.$at($checkin->verified_at).' by '.($checkin->verifier?->name ?? 'Former account').'.']
        : ['title' => 'Scan QR & check in', 'state' => 'next',
            'action' => ['href' => '#checkin-heading', 'label' => $checkinVerified ? 'Go to check-in' : 'Scan QR & check in']];
    // 2. Record payment
    $paymentTitle = $paymentFree ? 'Record payment' : 'Record payment ('.$fee.' received)';
    $steps[] = match (true) {
        $paymentFree => ['title' => $paymentTitle, 'state' => 'done', 'note' => $paymentStatus === \App\Enums\PaymentStatus::FeeNotRecorded ? 'No fee recorded for this historical request.' : 'No payment needed.'],
        $paymentStatus === \App\Enums\PaymentStatus::Paid => ['title' => $paymentTitle, 'state' => 'done',
            'note' => 'Paid '.$at($reservation->payment->paid_at).' by '.($reservation->payment->recorder?->name ?? 'Former account').'.'],
        $paymentStatus === \App\Enums\PaymentStatus::IntegrityIssue => ['title' => $paymentTitle, 'state' => 'locked',
            'action' => ['label' => 'Record payment'], 'reason' => app(\App\Services\ReservationPayments::class)->completionBlockReason($reservation)],
        ! $checkedIn => ['title' => $paymentTitle, 'state' => 'locked', 'action' => ['label' => 'Record payment'], 'reason' => 'Check in the resident first.'],
        default => ['title' => $paymentTitle, 'state' => 'next', 'action' => ['href' => '#payment-heading', 'label' => 'Go to payment']],
    };
    // 3. Print certificate (finalize first when there is no saved certificate yet)
    $printBlock = $certificateState['print_block'] ?? null;
    $steps[] = match (true) {
        $document && $certificateState['available'] && $certificateState['can_print'] => ['title' => 'Print certificate', 'state' => 'done',
            'note' => 'Finalized '.$at($document->generated_at).' by '.($document->generator?->name ?? 'Former Admin').'. You can print it again.',
            'action' => ['href' => route('admin.reservations.document.print', $reservation), 'label' => 'Print Certificate']],
        $document && ! $certificateState['available'] => ['title' => 'Print certificate', 'state' => 'locked', 'action' => ['label' => 'Print certificate'], 'reason' => $certificateState['message']],
        (bool) $document => ['title' => 'Print certificate', 'state' => 'locked', 'action' => ['label' => 'Print certificate'], 'reason' => $friendly($printBlock)],
        $finalizeBlock !== null => ['title' => 'Print certificate', 'state' => 'locked', 'action' => ['label' => 'Print certificate'], 'reason' => $friendly($finalizeBlock)],
        $canGenerateCertificate => ['title' => 'Print certificate', 'state' => 'next',
            'action' => ['href' => route('admin.reservations.document-preview.show', $reservation), 'label' => 'Preview & Finalize Certificate']],
        default => ['title' => 'Print certificate', 'state' => 'locked', 'action' => ['label' => 'Print certificate'],
            'reason' => 'A certificate cannot be generated for this request. See the Certificate section.'],
    };
    // 4. Mark as completed
    $steps[] = $completionBlockReason
        ? ['title' => 'Mark as completed', 'state' => 'locked', 'action' => ['label' => 'Mark as completed'], 'reason' => $friendly($completionBlockReason)]
        : ['title' => 'Mark as completed', 'state' => 'next', 'action' => ['href' => '#next-status', 'label' => 'Go to completion']];

    // Only the first unfinished step is "Next"; later open steps wait their turn.
    $seenNext = false;
    foreach ($steps as $i => $step) {
        if ($step['state'] === 'next') {
            if ($seenNext) {
                $steps[$i]['state'] = 'waiting';
            }
            $seenNext = true;
        }
    }
@endphp
<ol class="list-unstyled mb-0" aria-label="Pickup checklist" data-pickup-checklist>
    @foreach($steps as $i => $step)
        <li class="rv-note mb-2" data-step="{{ $i + 1 }}" data-state="{{ $step['state'] }}">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <strong>{{ $i + 1 }}. {{ $step['title'] }}</strong>
                <span @class(['rv-badge', 'is-green' => $step['state'] === 'done', 'is-gold' => $step['state'] === 'next', 'is-muted' => in_array($step['state'], ['locked', 'waiting'], true)])>{{ match($step['state']) { 'done' => 'Done', 'next' => 'Next', 'waiting' => 'Available', default => 'Locked' } }}</span>
            </div>
            @isset($step['note'])<p class="app-note mt-1 mb-0">{{ $step['note'] }}</p>@endisset
            @if(isset($step['action']))
                @if(in_array($step['state'], ['locked'], true))
                    <button type="button" class="btn btn-sm btn-outline-secondary mt-2" disabled>{{ $step['action']['label'] }}</button>
                    <p class="app-note mt-1 mb-0">{{ $step['reason'] }}</p>
                @else
                    <a @class(['btn btn-sm mt-2', 'btn-primary' => $step['state'] === 'next', 'btn-outline-primary' => $step['state'] !== 'next']) href="{{ $step['action']['href'] }}">{{ $step['action']['label'] }}</a>
                @endif
            @endif
        </li>
    @endforeach
</ol>
