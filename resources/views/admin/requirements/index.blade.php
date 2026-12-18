{{-- Service setup step 2: listahan ng requirements ng service. --}}
@extends('admin.services.setup')
@section('setup')
@if($errors->has('requirement'))<div class="alert alert-danger" role="alert">{{ $errors->first('requirement') }}</div>@endif
<x-ui.card icon="upload" title="Files residents upload" :subtitle="number_format($requirements->total()).' '.\Illuminate\Support\Str::plural('requirement', $requirements->total()).' · listed A to Z'" heading-id="requirements-heading" :padded="false" class="sv-list-card">
    @if($requirements->isEmpty())
        <x-ui.empty-state icon="document"><x-slot:title>{{ $requirements->total() ? 'No requirements on this page' : 'No requirements yet' }}</x-slot:title>
            @if($requirements->total())<a href="{{ route('admin.services.requirements.index', $service) }}">Back to the first page</a>@else<p>Add the files residents upload with their request, such as a valid ID. A service can also have none.</p>@endif
        </x-ui.empty-state>
    @else
        <ul class="sv-rows list-unstyled" aria-labelledby="requirements-heading">
            @foreach($requirements as $requirement)
                <li class="sv-row">
                    <span class="sv-row-icon" aria-hidden="true"><x-app-icon name="document"/></span>
                    <div class="sv-row-main">
                        <p class="sv-row-title">{{ $requirement->name }}</p>
                        @if($requirement->description)<p class="sv-row-text">{{ \Illuminate\Support\Str::limit($requirement->description, 140) }}</p>@endif
                        <p class="sv-row-badges">
                            <x-ui.badge :tone="$requirement->is_required ? 'warn' : 'neutral'">{{ $requirement->is_required ? 'Required' : 'Optional' }}</x-ui.badge>
                            @if($requirement->attachments_exists)<x-ui.badge tone="info" icon="lock">In use</x-ui.badge>@endif
                            @if($requirement->attachments_exists)<span class="sv-row-note">Residents uploaded this file, so it stays.</span>@endif
                        </p>
                    </div>
                    <div class="sv-row-actions">
                        <a class="btn btn-sm btn-secondary" href="{{ route('admin.services.requirements.edit', [$service, $requirement]) }}" aria-label="Edit {{ $requirement->name }}"><x-app-icon name="edit"/>Edit</a>
                        @unless($requirement->attachments_exists)
                            <form method="POST" action="{{ route('admin.services.requirements.destroy', [$service, $requirement]) }}"
                                data-confirm="Delete requirement?" data-confirm-detail="Delete {{ $requirement->name }} from this service? This permanently removes the requirement. The service and other requirements stay the same." data-confirm-action="Delete Requirement">
                                @csrf @method('DELETE')
                                <button type="submit" class="btn btn-sm btn-ghost sv-danger-link" data-saving-label="Deleting…" aria-label="Delete {{ $requirement->name }}"><x-app-icon name="trash"/>Delete</button>
                            </form>
                        @endunless
                    </div>
                </li>
            @endforeach
        </ul>
        <div class="rv-pagination sv-list-foot"><span class="app-note">Showing {{ $requirements->firstItem() }}–{{ $requirements->lastItem() }} of {{ $requirements->total() }} requirements</span>{{ $requirements->links('pagination.civic') }}</div>
    @endif
</x-ui.card>

<x-ui.card icon="plus" title="Add a requirement" subtitle="It appears for new requests right away." heading-id="add-requirement-heading">
    <form method="POST" action="{{ route('admin.services.requirements.store', $service) }}">
        @csrf
        @include('admin.requirements.fields', ['prefix' => 'requirement'])
        <div class="sv-form-foot"><button class="btn btn-primary" type="submit" data-saving-label="Adding…"><x-app-icon name="plus"/>Add Requirement</button></div>
    </form>
</x-ui.card>

<x-ui.action-bar class="sv-actions">
    <a class="btn btn-secondary" href="{{ $setup->previousUrl() }}"><x-app-icon name="chevron-left"/>Back</a>
    <a class="btn btn-primary" href="{{ $setup->nextUrl() }}">{{ $setup->nextLabel() }}<x-app-icon name="arrow"/></a>
</x-ui.action-bar>
@endsection
