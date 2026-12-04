@extends('layouts.authenticated')
@section('dashboard')
<section class="dashboard-panel service-catalog" aria-labelledby="sitios-heading">
    <div class="dashboard-panel-heading service-panel-heading">
        <div>
            <h2 id="sitios-heading">Sitios of Barangay Calayo</h2>
            <p class="panel-description">Residents choose their sitio from this list. Renaming updates residents' current address; existing requests and certificates keep their original address.</p>
        </div>
    </div>

    @if($errors->any())<div class="alert alert-danger mx-3" role="alert">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('admin.sitios.store') }}" class="row g-2 align-items-end mx-0 px-3 pb-3" data-service-submit aria-labelledby="add-sitio-heading">
        @csrf
        <h3 id="add-sitio-heading" class="h6 mb-1 col-12">Add a sitio</h3>
        <div class="col-sm-7 col-md-6">
            <label class="form-label" for="new-sitio-name">Name</label>
            <input id="new-sitio-name" name="name" class="form-control" maxlength="80" required value="{{ old('_new') ? old('name') : '' }}">
        </div>
        <div class="col-6 col-sm-3 col-md-2">
            <label class="form-label" for="new-sitio-order">Order <span class="text-secondary fw-normal">(optional)</span></label>
            <input id="new-sitio-order" name="sort_order" type="number" min="0" max="9999" class="form-control">
        </div>
        <input type="hidden" name="_new" value="1">
        <div class="col-6 col-sm-2"><button class="btn btn-primary w-100" type="submit"><x-app-icon name="plus"/>Add</button></div>
    </form>

    @if($sitios->isEmpty())
        <div class="service-empty"><span class="service-empty-icon"><x-app-icon name="globe"/></span><h3>No sitios yet</h3><p>Until you add one, residents type their street and zone / purok as before.</p></div>
    @else
        <ul class="list-unstyled mb-0 px-3 pb-3" aria-label="Sitios">
            @foreach($sitios as $sitio)
                <li class="rv-note mb-2" data-sitio-row="{{ $sitio->id }}">
                    <form method="POST" action="{{ route('admin.sitios.update', $sitio) }}" class="row g-2 align-items-end" data-service-submit>
                        @csrf @method('PATCH')
                        <div class="col-sm-6 col-lg-5">
                            <label class="form-label" for="sitio-name-{{ $sitio->id }}">Name</label>
                            <input id="sitio-name-{{ $sitio->id }}" name="name" class="form-control" maxlength="80" required value="{{ $sitio->name }}">
                        </div>
                        <div class="col-5 col-sm-2">
                            <label class="form-label" for="sitio-order-{{ $sitio->id }}">Order</label>
                            <input id="sitio-order-{{ $sitio->id }}" name="sort_order" type="number" min="0" max="9999" class="form-control" value="{{ $sitio->sort_order }}">
                        </div>
                        <div class="col-7 col-sm-4 col-lg-2"><button class="btn btn-outline-primary w-100" type="submit">Save</button></div>
                    </form>
                    <div class="d-flex flex-wrap align-items-center gap-2 mt-2">
                        <span @class(['service-status', 'is-active' => $sitio->is_active])>{{ $sitio->is_active ? 'Active' : 'Inactive' }}</span>
                        <span class="app-note">{{ $sitio->resident_profiles_count }} {{ $sitio->resident_profiles_count === 1 ? 'resident' : 'residents' }}</span>
                        <form method="POST" action="{{ route('admin.sitios.status', $sitio) }}" class="ms-auto" data-service-submit>
                            @csrf @method('PATCH')
                            <input type="hidden" name="is_active" value="{{ $sitio->is_active ? '0' : '1' }}">
                            <button class="btn btn-sm btn-outline-secondary" type="submit">{{ $sitio->is_active ? 'Deactivate' : 'Activate' }}</button>
                        </form>
                        @if($sitio->resident_profiles_count === 0)
                            <form method="POST" action="{{ route('admin.sitios.destroy', $sitio) }}" data-service-submit>
                                @csrf @method('DELETE')
                                <button class="btn btn-sm btn-outline-danger" type="submit" aria-label="Delete sitio {{ $sitio->name }}">Delete</button>
                            </form>
                        @else
                            <span class="app-note">In use — deactivate instead</span>
                        @endif
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</section>
@endsection
