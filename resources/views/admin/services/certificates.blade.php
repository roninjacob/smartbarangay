{{-- Service setup step 4: review at sample preview ng certificate. --}}
@extends('admin.services.setup')
@section('setup')
@if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif

<x-ui.card icon="check-circle" title="Review" :subtitle="$setup->ready() ? 'Everything residents need is set up.' : 'Review missing items and confirm how this service will be processed.'" heading-id="review-heading">
    <x-slot:actions><x-ui.badge :tone="$setup->ready() ? 'ok' : 'warn'" :icon="$setup->ready() ? 'check' : 'alert'">{{ $setup->readinessLabel() }}</x-ui.badge></x-slot:actions>
    @if($setup->officialsWarning())
        <p class="sv-callout is-warn" role="status" data-officials-warning>{{ $setup->officialsWarning() }} <a href="{{ $setup->officialsUrl() }}">Open Barangay officials</a></p>
    @endif
    <dl class="sv-summary" data-setup-summary>
        <div><dt>Service</dt><dd><strong>{{ $service->name }}</strong>@if($service->description)<span class="sv-summary-sub">{{ $service->description }}</span>@endif</dd><a class="btn btn-ghost btn-sm" href="{{ $setup->url(1) }}">Change<span class="visually-hidden"> details</span></a></div>
        <div><dt>Fee</dt><dd>{{ \App\Support\ServiceFee::format($service->fee_amount, 'Fee setup required') }}</dd><a class="btn btn-ghost btn-sm" href="{{ $setup->url(1) }}">Change<span class="visually-hidden"> fee</span></a></div>
        <div><dt>Requirements</dt><dd>@forelse($requirements as $requirement)<span class="sv-summary-item">{{ $requirement->name }} <small>{{ $requirement->is_required ? 'Required' : 'Optional' }}</small></span>@empty None @endforelse</dd><a class="btn btn-ghost btn-sm" href="{{ $setup->url(2) }}">Change<span class="visually-hidden"> requirements</span></a></div>
        <div><dt>Certificate</dt><dd>{{ $setup->workflow() }}<span class="sv-summary-sub">{{ $setup->documentDetail() }}</span></dd><a class="btn btn-ghost btn-sm" href="{{ $setup->url(3) }}">Change<span class="visually-hidden"> certificate</span></a></div>
    </dl>
</x-ui.card>

<x-ui.card icon="globe" title="Publish" heading-id="publish-heading" class="sv-publish">
    <div class="sv-publish-row">
        <span @class(['sv-publish-state', 'is-on' => $service->is_active]) aria-hidden="true"><x-app-icon :name="$service->is_active ? 'check' : 'minus'"/></span>
        <div class="min-w-0">
            <p class="sv-publish-title">{{ $service->is_active ? 'Active: residents can request it' : 'Inactive: hidden from residents' }}</p>
            <p class="sv-publish-text">{{ $service->is_active ? 'Deactivating keeps every past request and record.' : ($setup->activationWarning() ?? 'Everything is ready. Activate it so residents can request it.') }}</p>
        </div>
        <form method="POST" action="{{ route('admin.services.status', $service) }}"
            @if($service->is_active) data-confirm="Deactivate {{ $service->name }}?" data-confirm-detail="Residents can no longer request it. Existing requests and records are kept." data-confirm-action="Deactivate"
            @elseif($setup->activationWarning()) data-confirm="Activate {{ $service->name }}?" data-confirm-detail="{{ $setup->activationWarning() }}" data-confirm-action="Publish service" data-confirm-tone="primary" @endif>
            @csrf @method('PATCH')
            <input type="hidden" name="is_active" value="{{ $service->is_active ? '0' : '1' }}">
            <input type="hidden" name="next" value="review">
            @if(! $service->is_active && ! $setup->ready() && ! $setup->publishBlock())
                <label class="form-check mb-2"><input class="form-check-input" type="checkbox" name="confirm_setup" value="1" required> I confirm the setup described above.</label>
            @endif
            @error('is_active')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
            <button type="submit" @disabled(! $service->is_active && $setup->publishBlock()) class="btn {{ $service->is_active ? 'btn-secondary' : 'btn-primary' }}" data-saving-label="Saving…">{{ $service->is_active ? 'Deactivate' : 'Publish service' }}</button>
        </form>
    </div>
</x-ui.card>

<x-ui.card icon="document" title="Official Certificate PDF" :subtitle="$service->documentTemplate ? $service->documentTemplate->original_filename : 'No certificate PDF yet'" heading-id="certificate-preview-heading" class="sv-preview-card">
    @if($sampleData)
        <section class="sv-sample" data-certificate-sample aria-labelledby="sample-preview-heading">
            <script type="application/json" data-sample-data>{!! json_encode($sampleData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
            <header class="sv-sample-head">
                <h3 class="sv-sample-title" id="sample-preview-heading"><x-app-icon name="eye"/>Certificate with sample data</h3>
                <div class="dz-bar-group" role="group" aria-label="Preview pages" data-sample-controls hidden>
                    <button type="button" class="btn btn-secondary btn-sm" data-sample-previous aria-label="Previous page"><x-app-icon name="chevron-left"/></button>
                    <span class="dz-page" data-sample-page></span>
                    <button type="button" class="btn btn-secondary btn-sm" data-sample-next aria-label="Next page"><x-app-icon name="chevron"/></button>
                </div>
            </header>
            <p class="sv-sample-status" role="status" data-sample-status>Loading the preview…</p>
            <div class="sv-sample-stage"><div class="dz-sheet" data-sample-sheet hidden><canvas data-sample-canvas role="img" aria-label="Certificate preview with sample data"></canvas><canvas class="dz-text" data-sample-text aria-hidden="true"></canvas></div></div>
            <p class="sv-sample-note">Made-up sample details in the same font and places as the printed PDF. No resident record is used.</p>
        </section>
    @endif
    @include('admin.services.document-preview', ['previewHeading' => 'Preview Blank Template'])
    <div class="sv-file-actions">
        @if($preview['kind'] === 'pdf')
            <a class="btn btn-secondary btn-sm" href="{{ route('admin.services.template.preview', $service) }}" target="_blank" rel="noopener"><x-app-icon name="eye"/>Preview Blank Template</a>
            <a class="btn btn-secondary btn-sm" href="{{ route('admin.services.template.print', $service) }}"><x-app-icon name="print"/>Print Blank Template</a>
            <a class="btn btn-secondary btn-sm" href="{{ route('admin.services.template.download', $service) }}"><x-app-icon name="download"/>Download Blank PDF</a>
        @endif
    </div>
    <p class="sv-sample-note">Printing a blank copy does not change any request.</p>
</x-ui.card>

<x-ui.card icon="check" title="Approved requests" subtitle="Certificates waiting to be prepared for this service." heading-id="approved-heading" :padded="false" class="sv-list-card">
    @if($reservations->isEmpty())
        <x-ui.empty-state icon="inbox" title="No approved requests"><p>Approved requests for this service appear here.</p></x-ui.empty-state>
    @else
        <ul class="sv-rows list-unstyled" aria-labelledby="approved-heading">
            @foreach($reservations as $reservation)
                <li class="sv-row">
                    <span class="sv-row-icon" aria-hidden="true"><x-app-icon name="document"/></span>
                    <div class="sv-row-main">
                        <p class="sv-row-title">{{ $reservation->submitted_name }}</p>
                        <p class="sv-row-text">Request #{{ $reservation->id }} · {{ $reservation->appointment->date->format('M j, Y') }}</p>
                        @if(! $certificateStates[$reservation->id]['available'])<p class="sv-row-text">{{ $certificateStates[$reservation->id]['message'] }}</p>@endif
                        @if($certificateStates[$reservation->id]['print_block'] ?? null)<p class="sv-row-text">Print: {{ $certificateStates[$reservation->id]['print_block'] }}</p>@endif
                    </div>
                    <div class="sv-row-actions">
                        @if($certificateStates[$reservation->id]['available'])
                            <a class="btn btn-sm btn-secondary" href="{{ route('admin.reservations.generated.show', $reservation) }}">Preview Generated Document<span class="visually-hidden"> for Request #{{ $reservation->id }}</span></a>
                            <a class="btn btn-sm btn-secondary" href="{{ route('admin.reservations.generated.download', $reservation) }}">Download<span class="visually-hidden"> for Request #{{ $reservation->id }}</span></a>
                            @if($certificateStates[$reservation->id]['can_print'])<a class="btn btn-sm btn-primary" href="{{ route('admin.reservations.document.print', $reservation) }}">Print Certificate<span class="visually-hidden"> for Request #{{ $reservation->id }}</span></a>@endif
                        @endif
                        <a class="btn btn-sm btn-ghost" href="{{ route('admin.reservations.show', $reservation) }}">View Request</a>
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="sv-list-foot">{{ $reservations->links('pagination.civic', ['showSummary' => true]) }}</div>
    @endif
</x-ui.card>

<x-ui.action-bar class="sv-actions">
    <a class="btn btn-secondary" href="{{ $setup->previousUrl() }}"><x-app-icon name="chevron-left"/>Back</a>
    <a class="btn btn-primary" href="{{ route('admin.services.index') }}">{{ $setup->nextLabel() }}<x-app-icon name="arrow"/></a>
</x-ui.action-bar>
@endsection
