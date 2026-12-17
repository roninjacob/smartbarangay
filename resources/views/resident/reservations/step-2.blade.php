<h2 id="reservation-step-heading">{{ $documentTemplate ? 'What to bring and your information' : 'What to bring' }}</h2>
<p class="rv-step-lead">Requirements for <strong>{{ $service->name }}</strong>. Read the list before choosing your schedule.</p>

<div class="rr-need-card">
    <div class="rr-need-head">
        <h3>Files you will attach</h3>
        <span @class(['rr-fee', 'is-free' => $service->fee_amount !== null && (float) $service->fee_amount === 0.0])>Service Fee: {{ \App\View\Presenters\ResidentRequestCopy::fee($service->fee_amount) }}</span>
    </div>
    @if($service->serviceRequirements->isEmpty())
        <p class="app-note mb-0">No requirements have been listed for this service. Contact the barangay office if you need guidance on what to prepare.</p>
    @else
        <ul class="rr-checklist">
            @foreach($service->serviceRequirements as $requirement)
                <li>
                    <span @class(['rr-check-icon', 'is-required' => $requirement->is_required]) aria-hidden="true"><x-app-icon :name="$requirement->is_required ? 'check-circle' : 'document'"/></span>
                    <span class="min-w-0"><strong>{{ $requirement->name }}</strong> <span @class(['rv-tag', 'is-required' => $requirement->is_required])>{{ $requirement->is_required ? 'Required' : 'Optional' }}</span>@if($requirement->description)<p>{{ $requirement->description }}</p>@endif</span>
                </li>
            @endforeach
        </ul>
    @endif
    <div class="rv-upload-rules" aria-label="Upload rules"><span class="rv-badge is-muted"><x-app-icon name="upload"/>Upload files on the confirmation step</span><span class="rv-badge is-muted">PDF, JPG/JPEG or PNG</span><span class="rv-badge is-muted">Up to 5 MB per file</span></div>
</div>

<form method="POST" action="{{ route('resident.reservations.requirements.review') }}" autocomplete="off" data-unsaved="Document details">
    @csrf
    <input type="hidden" name="requirement_signature" value="{{ $requirementSignature }}">
    @include('resident.reservations.document-form')
    @if($documentTemplate)<p class="form-text">Continue to save your answers. Unsaved changes are lost if you open Profile / Account Settings first.</p>@endif
    <x-ui.action-bar><a href="{{ route('resident.reservations.create') }}" class="btn btn-secondary"><x-app-icon name="chevron-left"/>Back</a><button class="btn btn-primary btn-lg" type="submit" @disabled(!empty($missingProfileFields))>Continue <x-app-icon name="arrow"/></button></x-ui.action-bar>
</form>
