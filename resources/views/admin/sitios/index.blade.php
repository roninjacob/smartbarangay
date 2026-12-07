@extends('layouts.authenticated')
@section('dashboard')
<section class="dashboard-panel service-catalog" aria-labelledby="sitios-heading">
    <div class="dashboard-panel-heading service-panel-heading">
        <div>
            <h2 id="sitios-heading">Sitios of Barangay Calayo</h2>
            <p class="panel-description">Residents choose their sitio from this list when they register or update their profile.</p>
        </div>
    </div>

    @if($errors->any())<div class="alert alert-danger mx-3" role="alert">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('admin.sitios.store') }}" class="d-flex flex-wrap align-items-end gap-2 px-3 pb-3" data-service-submit aria-label="Add sitio">
        @csrf
        <div class="sitio-add-field">
            <label class="form-label" for="new-sitio-name">Add sitio</label>
            <input id="new-sitio-name" name="name" class="form-control" maxlength="80" required placeholder="Sitio name">
        </div>
        <button class="btn btn-primary" type="submit"><x-app-icon name="plus"/>Add</button>
    </form>

    @if($sitios->isEmpty())
        <x-ui.empty-state title="No sitios yet" icon="pin"><p>Until you add one, residents type their street and zone / purok as before.</p></x-ui.empty-state>
    @else
        {{-- On phones each row stacks: name and status, resident count, then the actions. --}}
        <div class="table-responsive" role="region" aria-label="Sitios table" tabindex="0">
            <table class="table dashboard-table sitio-table align-middle mb-0">
                <thead><tr class="d-none d-md-table-row"><th scope="col">Name</th><th scope="col">Residents</th><th scope="col">Status</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                @foreach($sitios as $sitio)
                    <tr class="d-block d-md-table-row" data-sitio-row="{{ $sitio->id }}">
                        <th scope="row" class="d-block d-md-table-cell border-0 px-2 px-md-3 pb-0 pb-md-2">{{ $sitio->name }}<x-ui.badge :tone="$sitio->is_active ? 'completed' : 'cancelled'" :icon="$sitio->is_active ? 'check-circle' : 'ban'" class="d-md-none ms-2">{{ $sitio->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></th>
                        <td class="d-block d-md-table-cell border-0 px-2 px-md-3 py-1 py-md-2"><span class="d-md-none">Residents: </span><a href="{{ route('admin.users.index', ['sitio' => $sitio->id]) }}" aria-label="{{ $sitio->resident_profiles_count }} residents in {{ $sitio->name }}">{{ $sitio->resident_profiles_count }}</a></td>
                        <td class="d-none d-md-table-cell"><x-ui.badge :tone="$sitio->is_active ? 'completed' : 'cancelled'" :icon="$sitio->is_active ? 'check-circle' : 'ban'">{{ $sitio->is_active ? 'Active' : 'Inactive' }}</x-ui.badge></td>
                        <td class="d-block d-md-table-cell px-2 px-md-3 pt-1 pt-md-2">
                            <div class="d-flex flex-wrap align-items-start gap-2">
                                <details>
                                    <summary class="btn btn-sm btn-outline-primary">Rename</summary>
                                    <form method="POST" action="{{ route('admin.sitios.update', $sitio) }}" class="mt-2" data-service-submit>
                                        @csrf @method('PATCH')
                                        <label class="form-label" for="sitio-name-{{ $sitio->id }}">New name</label>
                                        <input id="sitio-name-{{ $sitio->id }}" name="name" class="form-control" maxlength="80" required value="{{ $sitio->name }}">
                                        <p class="app-note my-2">This updates the address of {{ $sitio->resident_profiles_count }} {{ $sitio->resident_profiles_count === 1 ? 'resident' : 'residents' }}. Existing requests and certificates keep their original address.</p>
                                        <div class="form-check mb-2"><input id="confirm-rename-{{ $sitio->id }}" class="form-check-input" type="checkbox" name="confirm_rename" value="1" required><label class="form-check-label" for="confirm-rename-{{ $sitio->id }}">I confirm the new name.</label></div>
                                        <button class="btn btn-sm btn-primary" type="submit">Save name</button>
                                    </form>
                                </details>
                                <details>
                                    <summary class="btn btn-sm btn-outline-secondary">{{ $sitio->is_active ? 'Deactivate' : 'Activate' }}</summary>
                                    <form method="POST" action="{{ route('admin.sitios.status', $sitio) }}" class="mt-2" data-service-submit>
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="is_active" value="{{ $sitio->is_active ? '0' : '1' }}">
                                        <p class="app-note mb-2">{{ $sitio->is_active ? 'Residents already in this sitio keep it. It is no longer offered to new residents.' : 'Residents can choose this sitio again when they register or update their profile.' }}</p>
                                        <div class="form-check mb-2"><input id="confirm-status-{{ $sitio->id }}" class="form-check-input" type="checkbox" name="confirm_status" value="1" required><label class="form-check-label" for="confirm-status-{{ $sitio->id }}">I understand.</label></div>
                                        <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $sitio->is_active ? 'Deactivate sitio' : 'Activate sitio' }}</button>
                                    </form>
                                </details>
                                @if($sitio->resident_profiles_count === 0)
                                    <details>
                                        <summary class="btn btn-sm btn-outline-danger">Delete</summary>
                                        <form method="POST" action="{{ route('admin.sitios.destroy', $sitio) }}" class="mt-2" data-service-submit>
                                            @csrf @method('DELETE')
                                            <p class="app-note mb-2">No resident uses this sitio. Deleting removes it from the list.</p>
                                            <div class="form-check mb-2"><input id="confirm-delete-{{ $sitio->id }}" class="form-check-input" type="checkbox" name="confirm_delete" value="1" required><label class="form-check-label" for="confirm-delete-{{ $sitio->id }}">Delete {{ $sitio->name }}.</label></div>
                                            <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Delete sitio {{ $sitio->name }}">Delete sitio</button>
                                        </form>
                                    </details>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p class="app-note px-3 pt-3 mb-0">A sitio that residents use cannot be deleted. Deactivate it to hide it from new residents.</p>
    @endif
</section>
@endsection
