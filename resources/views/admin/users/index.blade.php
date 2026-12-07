@extends('layouts.authenticated')
@section('dashboard')
@php($activeFilters = $list->activeFilters())
<section class="dashboard-panel resident-account-catalog" aria-labelledby="resident-accounts-heading">
    <div class="dashboard-panel-heading"><div><h2 id="resident-accounts-heading">Barangay Calayo residents</h2><p class="panel-description">Find Resident accounts and manage access to barangay services.</p></div><span class="panel-count">{{ number_format($users->total()) }} {{ \Illuminate\Support\Str::plural('resident', $users->total()) }}</span></div>
    @if($errors->any())<div class="alert alert-danger mx-3" role="alert">{{ $errors->first() }}</div>@endif
    {{-- The search is always in view; the other filters open in a panel, with a chip for each active one. --}}
    <form method="GET" action="{{ route('admin.users.index') }}" class="resident-filters" data-resident-filters>
        <div class="resident-filter-bar">
            <div class="resident-filter-search"><label class="form-label" for="search">Search residents</label><input class="form-control" id="search" name="search" type="search" maxlength="255" value="{{ $filters['search'] ?? '' }}" placeholder="Name, email or contact number"></div>
            <button type="button" class="btn btn-secondary resident-filter-toggle" data-bs-toggle="collapse" data-bs-target="#resident-filter-panel" aria-expanded="{{ $activeFilters ? 'true' : 'false' }}" aria-controls="resident-filter-panel">
                <x-app-icon name="list"/>Filters
                @if($activeFilters)<span class="resident-filter-count">{{ count($activeFilters) }}<span class="visually-hidden"> active</span></span>@endif
            </button>
            <button type="submit" class="btn btn-primary"><x-app-icon name="search"/>Search</button>
        </div>
        <div @class(['collapse', 'show' => $activeFilters]) id="resident-filter-panel">
            <div class="resident-filter-grid">
                <div><label class="form-label" for="status">Account status</label><select class="form-select" id="status" name="status"><option value="">All accounts</option><option value="active" @selected(($filters['status'] ?? '') === 'active')>Active</option><option value="inactive" @selected(($filters['status'] ?? '') === 'inactive')>Inactive</option></select></div>
                <div><label class="form-label" for="verification">Email verification</label><select class="form-select" id="verification" name="verification"><option value="">All verification states</option><option value="verified" @selected(($filters['verification'] ?? '') === 'verified')>Verified</option><option value="unverified" @selected(($filters['verification'] ?? '') === 'unverified')>Unverified</option></select></div>
                <div><label class="form-label" for="residency">Residency approval</label><select class="form-select" id="residency" name="residency"><option value="">All residency states</option>@foreach(\App\Enums\ResidencyStatus::cases() as $state)<option value="{{ $state->value }}" @selected(($filters['residency'] ?? '') === $state->value)>{{ $state->label() }}</option>@endforeach</select></div>
                <div><label class="form-label" for="review">Residency review</label><select class="form-select" id="review" name="review"><option value="">All residents</option>@foreach($reviewQueues as $value => $label)<option value="{{ $value }}" @selected(($filters['review'] ?? '') === $value)>{{ $label }}</option>@endforeach</select></div>
                <div><label class="form-label" for="sitio">Sitio</label><select class="form-select" id="sitio" name="sitio"><option value="">All sitios</option><option value="none" @selected(($filters['sitio'] ?? '') === 'none')>Not set</option>@foreach($sitios as $sitioOption)<option value="{{ $sitioOption->id }}" @selected((string) ($filters['sitio'] ?? '') === (string) $sitioOption->id)>{{ $sitioOption->name }}@unless($sitioOption->is_active) (inactive)@endunless</option>@endforeach</select></div>
                <div class="resident-filter-actions"><button type="submit" class="btn btn-primary">Apply filters</button><a href="{{ route('admin.users.index') }}" class="btn btn-secondary">Clear</a></div>
            </div>
        </div>
        @if($activeFilters)
            <ul class="resident-filter-chips" aria-label="Active filters">
                @foreach($activeFilters as $chip)
                    <li><a class="resident-filter-chip" href="{{ $chip['removeUrl'] }}" data-filter-chip="{{ $chip['key'] }}">{{ $chip['label'] }}<x-app-icon name="close"/><span class="visually-hidden">, remove this filter</span></a></li>
                @endforeach
            </ul>
        @endif
    </form>
    @if($users->isEmpty())
        <x-ui.empty-state icon="users"><x-slot:title>{{ ($filters['search'] ?? '') === '' && empty($filters['status']) && empty($filters['verification']) && $users->total() === 0 ? 'No Resident accounts yet' : 'No matching residents on this page' }}</x-slot:title><p>Try another search or filter, or return to the full Resident list.</p><a href="{{ route('admin.users.index') }}" class="btn btn-secondary">View all residents</a></x-ui.empty-state>
    @else
        <x-ui.table label="Resident accounts table" caption="Resident accounts, contact numbers, sitio, access and verification status, registration dates and details." table-class="resident-account-table">
                <thead><tr><th scope="col">Resident</th><th scope="col">Contact number</th><th scope="col">Sitio</th><th scope="col">Account</th><th scope="col">Verification</th><th scope="col">Registered</th><th scope="col"><span class="visually-hidden">Action</span></th></tr></thead>
                <tbody>@foreach($users as $resident)
                    <tr>
                        <th scope="row"><div class="resident-identity"><x-resident-avatar :user="$resident" :initials="true"/><div class="min-w-0"><span class="resident-account-name">{{ $resident->name }}</span><span class="resident-account-contact">{{ $resident->email }}</span></div></div></th>
                        <td data-label="Contact number">{{ $resident->contact_number ?: 'Not provided' }}</td>
                        <td data-label="Sitio">{{ $resident->sitio_name ?? 'Not set' }}</td>
                        <td data-label="Account"><x-account-status :active="$resident->is_active"/></td>
                        <td data-label="Verification"><div class="resident-badges">
                            <x-ui.badge :tone="$resident->hasVerifiedEmail() ? 'completed' : 'pending'" :icon="$resident->hasVerifiedEmail() ? 'check' : 'alert'">{{ $resident->hasVerifiedEmail() ? 'Email verified' : 'Email not verified' }}</x-ui.badge>
                            <x-ui.badge :tone="$resident->residency_status->tone()" :icon="$resident->residency_status->icon()" data-residency-badge>{{ $resident->residency_status->label() }}</x-ui.badge>
                        </div></td>
                        <td data-label="Registered"><time datetime="{{ $resident->created_at->toIso8601String() }}">{{ $resident->created_at->timezone('Asia/Manila')->format('M j, Y') }}</time></td>
                        <td class="text-end"><a href="{{ route('admin.users.show', $resident) }}" class="btn btn-sm btn-secondary" aria-label="View Resident account #{{ $resident->id }}">View</a></td>
                    </tr>
                @endforeach</tbody>
        </x-ui.table>
        <div class="service-pagination"><span class="app-note">Showing {{ $users->firstItem() }}–{{ $users->lastItem() }} of {{ $users->total() }} residents</span>{{ $users->links('pagination.civic') }}</div>
    @endif
</section>
@endsection
