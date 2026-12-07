@extends('layouts.authenticated')
@section('dashboard')
<x-ui.page-header subtitle="Residents choose their sitio from this list when they register or update their profile."/>

<x-ui.card title="Add a sitio" heading-id="add-sitio-heading">
    <form method="POST" action="{{ route('admin.sitios.store') }}" class="st-add" data-service-submit>
        @csrf
        <div class="ui-field">
            <label class="form-label" for="new-sitio-name">Sitio name</label>
            <input id="new-sitio-name" name="name" @class(['form-control', 'is-invalid' => $errors->has('name') && ! old('confirm_rename')]) maxlength="80" required placeholder="For example: Sitio Ilaya" value="{{ old('confirm_rename') ? '' : old('name') }}">
        </div>
        <button class="btn btn-primary" type="submit" data-saving-label="Adding…"><x-app-icon name="plus"/>Add sitio</button>
    </form>
</x-ui.card>

<x-ui.card title="Sitios of Barangay Calayo" :subtitle="number_format($totals['all']).' '.\Illuminate\Support\Str::plural('sitio', $totals['all']).' · '.number_format($totals['active']).' active'" heading-id="sitios-heading" :padded="false" class="sv-list-card">
    <x-slot:actions>
        <form method="GET" action="{{ route('admin.sitios.index') }}" class="sv-search" role="search">
            <label class="visually-hidden" for="sitio-search">Search sitios</label>
            <x-app-icon name="search"/>
            <input class="form-control" id="sitio-search" name="search" type="search" maxlength="80" value="{{ $search }}" placeholder="Search sitios">
            <button type="submit" class="btn btn-secondary">Search</button>
        </form>
    </x-slot:actions>
    @if($errors->any())<div class="alert alert-danger mx-4 mt-3" role="alert">{{ $errors->first() }}</div>@endif
    @if($search !== '')<p class="sv-filter-note mx-4 mt-3"><x-app-icon name="search"/>Results for “{{ $search }}”. <a href="{{ route('admin.sitios.index') }}">Clear search</a></p>@endif

    @if($sitios->isEmpty())
        <x-ui.empty-state :title="$search !== '' ? 'No sitios match your search' : 'No sitios yet'" icon="pin"><p>Until you add one, residents type their street and zone / purok as before.</p></x-ui.empty-state>
    @else
        <ul class="sv-rows list-unstyled" aria-labelledby="sitios-heading">
            @foreach($sitios as $sitio)
                <li class="sv-row" data-sitio-row="{{ $sitio->id }}">
                    <span class="sv-row-icon" aria-hidden="true"><x-app-icon name="pin"/></span>
                    <div class="sv-row-main">
                        <p class="sv-row-title">{{ $sitio->name }}</p>
                        <p class="sv-row-badges">
                            <x-ui.badge :tone="$sitio->is_active ? 'ok' : 'neutral'" :icon="$sitio->is_active ? 'check-circle' : 'ban'">{{ $sitio->is_active ? 'Active' : 'Inactive' }}</x-ui.badge>
                            <a class="ui-badge tone-info" href="{{ route('admin.users.index', ['sitio' => $sitio->id]) }}" aria-label="{{ $sitio->resident_profiles_count }} {{ \Illuminate\Support\Str::plural('resident', $sitio->resident_profiles_count) }} in {{ $sitio->name }}"><x-app-icon name="users"/>{{ $sitio->resident_profiles_count }} {{ \Illuminate\Support\Str::plural('resident', $sitio->resident_profiles_count) }}</a>
                        </p>
                        <details class="st-details mt-2">
                            <summary class="btn btn-sm btn-ghost"><x-app-icon name="edit"/>Rename</summary>
                            <form method="POST" action="{{ route('admin.sitios.update', $sitio) }}" class="st-rename mt-2" data-service-submit
                                data-confirm="Rename {{ $sitio->name }}?" data-confirm-detail="This updates the address of {{ $sitio->resident_profiles_count }} {{ \Illuminate\Support\Str::plural('resident', $sitio->resident_profiles_count) }}. Existing requests and certificates keep their original address." data-confirm-action="Save name" data-confirm-tone="primary">
                                @csrf @method('PATCH')
                                <label class="visually-hidden" for="sitio-name-{{ $sitio->id }}">New name for {{ $sitio->name }}</label>
                                <input id="sitio-name-{{ $sitio->id }}" name="name" class="form-control" maxlength="80" required value="{{ $sitio->name }}">
                                <input type="hidden" name="confirm_rename" value="" data-confirm-value="1">
                                <noscript><div class="form-check"><input id="confirm-rename-{{ $sitio->id }}" class="form-check-input" type="checkbox" name="confirm_rename" value="1" required><label class="form-check-label" for="confirm-rename-{{ $sitio->id }}">I confirm the new name.</label></div></noscript>
                                <button class="btn btn-sm btn-primary" type="submit" data-saving-label="Saving…">Save name</button>
                            </form>
                        </details>
                    </div>
                    <div class="sv-row-actions">
                        <form method="POST" action="{{ route('admin.sitios.status', $sitio) }}" data-service-submit
                            data-confirm="{{ $sitio->is_active ? 'Deactivate' : 'Activate' }} {{ $sitio->name }}?"
                            data-confirm-detail="{{ $sitio->is_active ? 'Residents already in this sitio keep it. It is no longer offered to new residents.' : 'Residents can choose this sitio again when they register or update their profile.' }}"
                            data-confirm-action="{{ $sitio->is_active ? 'Deactivate sitio' : 'Activate sitio' }}" @unless($sitio->is_active) data-confirm-tone="primary" @endunless>
                            @csrf @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $sitio->is_active ? '0' : '1' }}">
                            <input type="hidden" name="confirm_status" value="" data-confirm-value="1">
                            <noscript><div class="form-check"><input id="confirm-status-{{ $sitio->id }}" class="form-check-input" type="checkbox" name="confirm_status" value="1" required><label class="form-check-label" for="confirm-status-{{ $sitio->id }}">I understand.</label></div></noscript>
                            <button class="btn btn-sm btn-secondary" type="submit" data-saving-label="Saving…">{{ $sitio->is_active ? 'Deactivate' : 'Activate' }}</button>
                        </form>
                        @if($sitio->resident_profiles_count === 0)
                            <form method="POST" action="{{ route('admin.sitios.destroy', $sitio) }}" data-service-submit
                                data-confirm="Delete {{ $sitio->name }}?" data-confirm-detail="No resident uses this sitio. Deleting removes it from the list." data-confirm-action="Delete sitio">
                                @csrf @method('DELETE')
                                <input type="hidden" name="confirm_delete" value="" data-confirm-value="1">
                                <noscript><div class="form-check"><input id="confirm-delete-{{ $sitio->id }}" class="form-check-input" type="checkbox" name="confirm_delete" value="1" required><label class="form-check-label" for="confirm-delete-{{ $sitio->id }}">Delete {{ $sitio->name }}.</label></div></noscript>
                                <button class="btn btn-sm btn-ghost sv-danger-link" type="submit" aria-label="Delete sitio {{ $sitio->name }}" data-saving-label="Deleting…"><x-app-icon name="trash"/>Delete</button>
                            </form>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
        <p class="sv-list-foot app-note mb-0">A sitio that residents use cannot be deleted. Deactivate it to hide it from new residents.</p>
    @endif
</x-ui.card>
@endsection
