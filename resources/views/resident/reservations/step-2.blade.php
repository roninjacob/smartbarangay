<section class="rr-need-card" aria-labelledby="need-heading">
    <div class="rr-need-head">
        <h3 id="need-heading">Files you will attach</h3>
        <span @class(['rr-fee', 'is-free' => $service->fee_amount !== null && (float) $service->fee_amount === 0.0])>Service Fee: {{ $wizard->fee($service->fee_amount) }}</span>
    </div>
    @if($service->serviceRequirements->isEmpty())
        <p class="app-note mb-0">No requirements have been listed for this service. Contact the barangay office if you need guidance on what to prepare.</p>
    @else
        <ul class="rr-checklist">
            @foreach($service->serviceRequirements as $requirement)
                <li style="--card-i: {{ min($loop->index, 8) }}">
                    <span @class(['rr-check-icon', 'is-required' => $requirement->is_required]) aria-hidden="true"><x-app-icon :name="$requirement->is_required ? 'check-circle' : 'document'"/></span>
                    <span class="min-w-0"><strong>{{ $requirement->name }}</strong> <span @class(['rv-tag', 'is-required' => $requirement->is_required])>{{ $requirement->is_required ? 'Required' : 'Optional' }}</span>@if($requirement->description)<p>{{ $requirement->description }}</p>@endif</span>
                </li>
            @endforeach
        </ul>
        <ul class="rr-tips" aria-label="Upload rules">
            <li><x-app-icon name="camera"/><span><b>A clear photo is fine</b>PDF, JPG or PNG</span></li>
            <li><x-app-icon name="download"/><span><b>Up to 5 MB</b>for each file</span></li>
            <li><x-app-icon name="upload"/><span><b>Not yet</b>You attach them in the last step</span></li>
        </ul>
    @endif
</section>

<form method="POST" action="{{ route('resident.reservations.requirements.review') }}" autocomplete="off" data-document-inputs data-unsaved="Document details">
    @csrf
    <input type="hidden" name="requirement_signature" value="{{ $requirementSignature }}">
    @include('resident.reservations.document-form')
    @if($documentTemplate)<p class="form-text">Continue to save your answers. Unsaved changes are lost if you open Profile / Account Settings first.</p>@endif
    <x-ui.action-bar><a href="{{ route('resident.reservations.create') }}" class="btn btn-secondary"><x-app-icon name="chevron-left"/>Back</a><button class="btn btn-primary btn-lg" type="submit" @disabled(!empty($missingProfileFields))>Continue <x-app-icon name="arrow"/></button></x-ui.action-bar>
</form>
