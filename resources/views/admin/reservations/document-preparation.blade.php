@if($reservation->status->canPrepareDocument() || $reservation->document?->mime_type === 'application/pdf')
<x-ui.card icon="document" title="Certificate" heading-id="certificate-heading" class="rq-card" data-reveal>
    <p class="app-note">Certificate is finalized after check-in. Print Certificate uses this request’s saved personalized PDF and does not change request status.</p>
    @if($reservation->document?->mime_type === 'application/pdf')
        @include('reservations.generated-actions', ['documentRole' => 'admin'])
    @else
        <p class="alert alert-info" role="status">{{ $certificateState['message'] }}</p>
        @if($canGenerateCertificate)
            <a class="btn btn-primary mb-3" href="{{ route('admin.reservations.document-preview.show', $reservation) }}">Preview &amp; Finalize Certificate</a>
            <p class="app-note">Uses the information and layout saved with this request. A generated certificate is retained without overwriting.</p>
        @elseif($documentPreviewAvailable && $finalizeBlock)
            <p class="app-note">Finalize: {{ $finalizeBlock }}@if($officialsUrl) <a href="{{ $officialsUrl }}">Open Barangay officials</a>@endif</p>
        @elseif(!$reservation->document)
            <p class="app-note">Generation is unavailable because the original PDF or complete historical information is missing. Do not substitute the current profile or layout.</p>
        @endif
    @endif
</x-ui.card>
@endif
