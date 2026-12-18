{{-- Service setup step 1: details at fee ng service. --}}
@extends('admin.services.setup')
@section('setup')
<form method="POST" action="{{ $service->exists ? route('admin.services.update', $service) : route('admin.services.store') }}" class="sv-form" autocomplete="off" data-unsaved="Service details" data-draft="service" data-error-summary>
    @csrf
    @if($service->exists) @method('PUT')<input type="hidden" name="edit_revision" value="{{ is_string(old('edit_revision')) ? old('edit_revision') : $editRevision }}"> @endif
    @if($errors->any())<div class="alert alert-danger" role="alert">Please correct the highlighted fields. @error('edit_revision')<p class="mb-2 mt-2">{{ $message }}</p><a class="btn btn-secondary" href="{{ route('admin.services.edit', $service) }}">Reload current details</a>@enderror</div>@endif
    <x-ui.card icon="cash" title="Details & fee" :subtitle="$service->exists ? 'Changes apply to new requests only.' : 'New services start active. You can switch it off in the last step.'" heading-id="service-details-heading">
        @if($service->exists)<p class="sv-status-line">Status: <x-ui.badge :tone="$service->is_active ? 'ok' : 'neutral'">{{ $service->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></p>@endif
        <div class="sv-fields">
            <div class="ui-field">
                <label for="service-name" class="form-label">Service / Document Name <span class="sv-optional">(required)</span></label>
                <input id="service-name" name="name" type="text" @class(['form-control', 'is-invalid' => $errors->has('name')]) value="{{ is_string(old('name', $service->name)) ? old('name', $service->name) : '' }}" required maxlength="255" placeholder="For example: Barangay Clearance" aria-describedby="service-name-help{{ $errors->has('name') ? ' service-name-error' : '' }}" @if($errors->has('name')) aria-invalid="true" @endif>
                <p id="service-name-help" class="form-text">What residents see when they choose a service. Each name is used once.</p>
                @error('name')<p id="service-name-error" class="invalid-feedback d-block">{{ $message }}</p>@enderror
            </div>
            <div class="ui-field">
                <label for="service-description" class="form-label">Description <span class="sv-optional">(optional)</span></label>
                <textarea id="service-description" name="description" rows="4" maxlength="5000" @class(['form-control', 'is-invalid' => $errors->has('description')]) placeholder="What the document is for, in one or two sentences." aria-describedby="service-description-help{{ $errors->has('description') ? ' service-description-error' : '' }}" @if($errors->has('description')) aria-invalid="true" @endif>{{ is_string(old('description', $service->description)) ? old('description', $service->description) : '' }}</textarea>
                <p id="service-description-help" class="form-text">Up to 5,000 characters.</p>
                @error('description')<p id="service-description-error" class="invalid-feedback d-block">{{ $message }}</p>@enderror
            </div>
            <div class="ui-field">
                <label for="service-fee" class="form-label">Service Fee (₱) <span class="sv-optional">(required)</span></label>
                @if($service->exists && $service->fee_amount === null)<p class="sv-inline-warning"><x-app-icon name="alert"/>Fee setup required. Residents cannot request this service until a fee is saved.</p>@endif
                <div class="sv-amount">
                    <span aria-hidden="true">₱</span>
                    <input id="service-fee" name="fee_amount" type="number" min="0" max="99999999.99" step="0.01" required inputmode="decimal" placeholder="0.00" @class(['form-control', 'is-invalid' => $errors->has('fee_amount')]) value="{{ is_scalar(old('fee_amount', $service->fee_amount)) ? old('fee_amount', $service->fee_amount) : '' }}" aria-describedby="service-fee-help{{ $errors->has('fee_amount') ? ' service-fee-error' : '' }}" @if($errors->has('fee_amount')) aria-invalid="true" @endif>
                </div>
                <p id="service-fee-help" class="form-text">Enter 0.00 for a free service. Existing reservations retain their original fee.</p>
                @error('fee_amount')<p id="service-fee-error" class="invalid-feedback d-block">{{ $message }}</p>@enderror
            </div>
        </div>
        <div class="sv-live-card" data-service-preview hidden>
            <x-certificate-art/>
            <div class="min-w-0">
                <small>Service preview</small>
                <strong data-preview-name></strong>
                <p data-preview-description></p>
            </div>
            <span data-preview-fee></span>
        </div>
    </x-ui.card>
    <x-ui.action-bar class="sv-actions">
        <a class="btn btn-secondary" href="{{ route('admin.services.index') }}">Back to services</a>
        <span class="sv-actions-end">
            @if($service->exists)<button class="btn btn-ghost" type="submit" data-saving-label="Saving…">Save and close</button>@endif
            <button class="btn btn-primary" type="submit" name="next" value="requirements" data-saving-label="Saving…">{{ $service->exists ? 'Save and continue' : 'Create and continue' }}<x-app-icon name="arrow"/></button>
        </span>
    </x-ui.action-bar>
</form>
@endsection
