{{-- Service setup step 2: form ng isang requirement. --}}
@extends('admin.services.setup')
@section('setup')
<form method="POST" action="{{ $requirement->exists ? route('admin.services.requirements.update', [$service, $requirement]) : route('admin.services.requirements.store', $service) }}" autocomplete="off" data-unsaved="Requirement" data-draft="requirement">
    @csrf
    @if($requirement->exists) @method('PUT') @endif
    @if($errors->any())<div class="alert alert-danger" role="alert">Please correct the highlighted fields.</div>@endif
    <x-ui.card icon="upload" :title="$requirement->exists ? 'Edit requirement' : 'Add a requirement'" subtitle="Changes apply to new requests. Files already uploaded stay as they are." heading-id="requirement-form-heading">
        @include('admin.requirements.fields', ['prefix' => 'requirement'])
    </x-ui.card>
    <x-ui.action-bar class="sv-actions">
        <a class="btn btn-secondary" href="{{ route('admin.services.requirements.index', $service) }}">Cancel</a>
        <button class="btn btn-primary" type="submit" data-saving-label="Saving…">{{ $requirement->exists ? 'Save Changes' : 'Add Requirement' }}</button>
    </x-ui.action-bar>
</form>
@endsection
