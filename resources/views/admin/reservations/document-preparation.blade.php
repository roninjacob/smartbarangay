{{--
    Certificate ng request na ito: i-print na, o kung bakit hindi pa. Naka-record pa rin at nasa ibaba ang
    na-void na kopya.
--}}
@if($reservation->status->canPrepareDocument() || $reservation->document?->mime_type === 'application/pdf' || $voidedDocument)
<x-ui.card icon="document" title="Certificate" heading-id="certificate-heading" class="rq-card" data-reveal>
    @if($reservation->document?->mime_type === 'application/pdf')
        @include('reservations.generated-actions', ['documentRole' => 'admin'])
    @elseif($reservation->status->canPrepareDocument())
        @if($canGenerateCertificate)
            <div class="rq-print">
                <span class="rq-print-icon" aria-hidden="true"><x-app-icon name="print"/></span>
                <div class="min-w-0"><strong>Not printed yet</strong><p>{{ $reservation->status === \App\Enums\ReservationStatus::Approved ? 'Print before marking this request Ready for Pickup.' : 'Print before releasing the certificate.' }}</p></div>
                <div class="rq-print-actions">
                    @include('admin.reservations.print-now')
                    <a class="btn btn-secondary" href="{{ route('admin.reservations.document-preview.show', $reservation) }}">Preview &amp; Finalize Certificate</a>
                </div>
            </div>
        @elseif($documentPreviewAvailable && $finalizeBlock)
            <p class="rq-lock" data-print-lock><x-app-icon name="lock"/><span>{{ $finalizeBlock }}@if($officialsUrl) <a href="{{ $officialsUrl }}">Open Barangay officials</a>@endif</span></p>
            <a class="btn btn-secondary mt-3" href="{{ route('admin.reservations.document-preview.show', $reservation) }}"><x-app-icon name="eye"/>Preview Document</a>
        @else
            <p class="app-note mb-0">Generation is unavailable because the original PDF or complete historical information is missing. Do not substitute the current profile or layout.</p>
        @endif
    @endif
    @if($canCorrect && $reservation->document)<p class="rq-correct-link"><a class="panel-link" href="{{ route('admin.reservations.details.edit', $reservation) }}"><x-app-icon name="edit"/>Wrong details or damaged copy? Correct or reprint</a></p>@endif
    @if($voidedDocument)
        <div class="rq-void" data-voided-certificate>
            <span class="rq-void-stamp" aria-hidden="true">VOID</span>
            <div class="min-w-0">
                <strong>{{ $reservation->document ? 'Earlier copy — void' : 'Void — not released' }}</strong>
                <p>{{ $voidedDocument->void_reason }} · {{ $voidedDocument->voided_at->timezone('Asia/Manila')->format('M j, Y, g:i A') }}</p>
                @if($voidedDocument->printed_at)<p><b>{{ \App\Services\CertificatePrints::DESTROY_COPY }}</b></p>@endif
            </div>
        </div>
    @endif
</x-ui.card>
@endif
