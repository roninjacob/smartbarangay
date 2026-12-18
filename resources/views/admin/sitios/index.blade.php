{{-- Settings > Sitios page ni admin. --}}
@extends('layouts.authenticated')
@section('dashboard')
<x-ui.page-hero heading-id="sitios-page-heading" eyebrow="Settings" icon="pin" title="The sitios of Barangay Calayo" art="sitios"
    text="The sitios residents choose for their address."/>

<x-ui.card icon="pin" title="All sitios" :subtitle="$summary" heading-id="sitios-heading" :padded="false" class="st-card" data-sitio-list data-reveal>
    <x-slot:actions>
        <form method="GET" action="{{ route('admin.sitios.index') }}" class="sv-search st-search" role="search">
            <label class="visually-hidden" for="sitio-search">Search sitios</label>
            <x-app-icon name="search"/>
            <input class="form-control" id="sitio-search" name="search" type="search" maxlength="80" value="{{ $search }}" placeholder="Search sitios" autocomplete="off" data-sitio-filter>
        </form>
        <a class="btn btn-primary" href="#sitio-add" data-dialog-open="sitio-add"><x-app-icon name="plus"/>Add sitio</a>
    </x-slot:actions>
    @if($errors->has('sitio'))<div class="alert alert-danger st-alert" role="alert">{{ $errors->first('sitio') }}</div>@endif
    @if($search !== '')<p class="sv-filter-note st-alert"><x-app-icon name="search"/>Results for “{{ $search }}”. <a href="{{ route('admin.sitios.index') }}">Clear search</a></p>@endif

    @if($sitios->isEmpty())
        <x-ui.empty-state :title="$search !== '' ? 'No sitios match your search' : 'No sitios yet'" icon="pin"><p>Until you add one, residents type their street and zone / purok as before.</p></x-ui.empty-state>
    @else
        <x-ui.table label="Sitios table" caption="Sitios with their resident count, status and actions." table-class="st-table">
            <thead><tr><th scope="col">Sitio</th><th scope="col">Residents</th><th scope="col">Status</th><th scope="col" class="st-actions-head">Actions</th></tr></thead>
            <tbody>
                @foreach($sitios as $row)
                    <tr data-sitio-row="{{ $row['sitio']->id }}" data-sitio-name="{{ mb_strtolower($row['sitio']->name) }}">
                        <th scope="row"><span class="st-name"><span class="st-name-icon" aria-hidden="true"><x-app-icon name="pin"/></span><span class="min-w-0">{{ $row['sitio']->name }}</span></span></th>
                        <td data-label="Residents"><a class="st-count" href="{{ route('admin.users.index', ['sitio' => $row['sitio']->id]) }}" aria-label="{{ $row['residents'] }} in {{ $row['sitio']->name }}"><x-app-icon name="users"/>{{ $row['residents'] }}</a><span class="st-share" aria-hidden="true"><span style="width:{{ $row['share'] }}%"></span></span></td>
                        <td data-label="Status"><x-ui.badge :tone="$row['sitio']->is_active ? 'ok' : 'neutral'" :icon="$row['sitio']->is_active ? 'check-circle' : 'ban'">{{ $row['sitio']->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                        <td class="st-actions">
                            <a class="btn btn-sm btn-ghost" href="#sitio-rename-{{ $row['sitio']->id }}" data-dialog-open="sitio-rename-{{ $row['sitio']->id }}" aria-label="Rename {{ $row['sitio']->name }}"><x-app-icon name="edit"/>Rename</a>
                            <form method="POST" action="{{ route('admin.sitios.status', $row['sitio']) }}"
                                data-confirm="{{ $row['sitio']->is_active ? 'Deactivate' : 'Activate' }} {{ $row['sitio']->name }}?"
                                data-confirm-detail="{{ $row['sitio']->is_active ? 'Residents already in this sitio keep it. It is no longer offered to new residents.' : 'Residents can choose this sitio again when they register or update their profile.' }}"
                                data-confirm-action="{{ $row['sitio']->is_active ? 'Deactivate sitio' : 'Activate sitio' }}" @unless($row['sitio']->is_active) data-confirm-tone="primary" @endunless>
                                @csrf @method('PATCH')
                                <input type="hidden" name="is_active" value="{{ $row['sitio']->is_active ? '0' : '1' }}">
                                <input type="hidden" name="confirm_status" value="" data-confirm-value="1">
                                <noscript><div class="form-check"><input id="confirm-status-{{ $row['sitio']->id }}" class="form-check-input" type="checkbox" name="confirm_status" value="1" required><label class="form-check-label" for="confirm-status-{{ $row['sitio']->id }}">I understand.</label></div></noscript>
                                <button class="btn btn-sm btn-secondary" type="submit" data-saving-label="Saving…" aria-label="{{ $row['sitio']->is_active ? 'Deactivate' : 'Activate' }} {{ $row['sitio']->name }}">{{ $row['sitio']->is_active ? 'Deactivate' : 'Activate' }}</button>
                            </form>
                            @if($row['deletable'])
                                <form method="POST" action="{{ route('admin.sitios.destroy', $row['sitio']) }}"
                                    data-confirm="Delete {{ $row['sitio']->name }}?" data-confirm-detail="No resident uses this sitio. Deleting removes it from the list." data-confirm-action="Delete sitio">
                                    @csrf @method('DELETE')
                                    <input type="hidden" name="confirm_delete" value="" data-confirm-value="1">
                                    <noscript><div class="form-check"><input id="confirm-delete-{{ $row['sitio']->id }}" class="form-check-input" type="checkbox" name="confirm_delete" value="1" required><label class="form-check-label" for="confirm-delete-{{ $row['sitio']->id }}">Delete {{ $row['sitio']->name }}.</label></div></noscript>
                                    <button class="btn btn-sm btn-ghost sv-danger-link" type="submit" aria-label="Delete sitio {{ $row['sitio']->name }}" data-saving-label="Deleting…"><x-app-icon name="trash"/>Delete</button>
                                </form>
                            @else
                                <span class="st-locked" title="{{ $row['deleteHint'] }}">
                                    <button class="btn btn-sm btn-ghost" type="button" disabled aria-describedby="sitio-delete-hint-{{ $row['sitio']->id }}"><x-app-icon name="trash"/>Delete</button>
                                    <span class="st-hint" id="sitio-delete-hint-{{ $row['sitio']->id }}">{{ $row['deleteHint'] }}</span>
                                </span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </x-ui.table>
        <div class="st-no-match" hidden data-sitio-no-match>
            <x-ui.empty-state title="No sitios match your search" icon="search"><p>Try another name, or clear the search.</p></x-ui.empty-state>
        </div>
        <p class="visually-hidden" role="status" aria-live="polite" data-sitio-filter-status></p>
    @endif
</x-ui.card>

{{--
    Maliit na dialogs. Kapag may JavaScript, modal sila; kapag wala, ipinapakita sila sa page gamit ang
    #target ng link.
--}}
<dialog class="st-dialog" id="sitio-add" aria-labelledby="sitio-add-title" @if($reopen === 'add') data-dialog-autoopen @endif>
    <form method="POST" action="{{ route('admin.sitios.store') }}" class="st-dialog-body">
        @csrf
        <div class="st-dialog-head"><span class="ui-confirm-icon" aria-hidden="true"><x-app-icon name="pin"/></span><h2 class="st-dialog-title" id="sitio-add-title">Add a sitio</h2></div>
        <div class="ui-field">
            <label class="form-label" for="new-sitio-name">Sitio name</label>
            <input id="new-sitio-name" name="name" @class(['form-control', 'is-invalid' => $reopen === 'add']) maxlength="80" required placeholder="For example: Sitio Ilaya" value="{{ $reopen === 'add' ? old('name') : '' }}" @if($reopen === 'add') aria-invalid="true" aria-describedby="new-sitio-error" @endif>
            @if($reopen === 'add')<p class="invalid-feedback d-block" id="new-sitio-error">{{ $errors->first('name') }}</p>@endif
        </div>
        <div class="st-dialog-actions">
            <a class="btn btn-secondary" href="#" data-dialog-close>Cancel</a>
            <button class="btn btn-primary" type="submit" data-saving-label="Saving…">Save</button>
        </div>
    </form>
</dialog>
@foreach($sitios as $row)
    <dialog class="st-dialog" id="sitio-rename-{{ $row['sitio']->id }}" aria-labelledby="sitio-rename-title-{{ $row['sitio']->id }}" @if($reopen === 'rename-'.$row['sitio']->id) data-dialog-autoopen @endif>
        <form method="POST" action="{{ route('admin.sitios.update', $row['sitio']) }}" class="st-dialog-body">
            @csrf @method('PATCH')
            <div class="st-dialog-head"><span class="ui-confirm-icon" aria-hidden="true"><x-app-icon name="edit"/></span><h2 class="st-dialog-title" id="sitio-rename-title-{{ $row['sitio']->id }}">Rename {{ $row['sitio']->name }}</h2></div>
            <div class="ui-field">
                <label class="form-label" for="sitio-name-{{ $row['sitio']->id }}">New name</label>
                <input id="sitio-name-{{ $row['sitio']->id }}" name="name" @class(['form-control', 'is-invalid' => $reopen === 'rename-'.$row['sitio']->id]) maxlength="80" required value="{{ $reopen === 'rename-'.$row['sitio']->id ? old('name') : $row['sitio']->name }}" aria-describedby="sitio-rename-note-{{ $row['sitio']->id }}">
                @if($reopen === 'rename-'.$row['sitio']->id)<p class="invalid-feedback d-block">{{ $errors->first('name') }}</p>@endif
            </div>
            <p class="st-dialog-note" id="sitio-rename-note-{{ $row['sitio']->id }}">{{ $row['renameNote'] }}</p>
            <input type="hidden" name="confirm_rename" value="1">
            <input type="hidden" name="sitio_form" value="rename-{{ $row['sitio']->id }}">
            <div class="st-dialog-actions">
                <a class="btn btn-secondary" href="#" data-dialog-close>Cancel</a>
                <button class="btn btn-primary" type="submit" data-saving-label="Saving…">Save name</button>
            </div>
        </form>
    </dialog>
@endforeach
@endsection
