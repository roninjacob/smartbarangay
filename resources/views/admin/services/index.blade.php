{{-- Services & documents page ni admin: listahan ng services at setup status. --}}
@extends('layouts.authenticated')
@section('dashboard')
<x-ui.page-hero heading-id="services-heading" eyebrow="Settings" icon="services" title="The documents residents can request" art="services"
    text="Set up the documents residents can request: the fee, the files they upload and the certificate.">
    <x-slot:actions><a class="btn btn-primary" href="{{ route('admin.services.create') }}"><x-app-icon name="plus"/>New service</a></x-slot:actions>
</x-ui.page-hero>

<section class="ui-stats is-3" aria-label="Services on this page">
    <x-ui.stat compact class="tone-completed" label="Active" :value="$pageCounts['active']" icon="check" note="Residents can request these"/>
    <x-ui.stat compact class="tone-approved" label="Ready" :value="$pageCounts['ready']" icon="document" note="Fee, requirements and certificate set"/>
    <x-ui.stat compact class="tone-cancelled" label="Inactive" :value="$pageCounts['inactive']" icon="services" note="Hidden from residents"/>
</section>

<section class="ui-section sv-catalog" aria-labelledby="catalog-heading">
    <header class="ui-section-head">
        <div class="min-w-0">
            <h2 class="ui-section-title" id="catalog-heading">All services</h2>
            <p class="ui-section-sub">{{ number_format($services->total()) }} {{ \Illuminate\Support\Str::plural('service', $services->total()) }}</p>
        </div>
        <form method="GET" action="{{ route('admin.services.index') }}" class="sv-search" role="search">
            <label class="visually-hidden" for="service-search">Search services</label>
            <x-app-icon name="search"/>
            <input class="form-control" id="service-search" name="search" type="search" maxlength="255" value="{{ $search }}" placeholder="Search services">
            @if($setupFilter)<input type="hidden" name="setup" value="{{ $setupFilter }}">@endif
            <button type="submit" class="btn btn-secondary">Search</button>
        </form>
    </header>
    @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
    @if($setupFilter === 'fee_missing')<p class="sv-filter-note" data-service-setup-filter><x-app-icon name="info"/>Showing active services without a fee. Set a fee so residents can request them. <a href="{{ route('admin.services.index') }}">Show all services</a></p>@endif
    @if($search !== '')<p class="sv-filter-note"><x-app-icon name="search"/>Results for “{{ $search }}”. <a href="{{ route('admin.services.index', array_filter(['setup' => $setupFilter])) }}">Clear search</a></p>@endif

    @if($services->isEmpty())
        <div class="ui-card">
            <x-ui.empty-state icon="services">
                <x-slot:title>{{ $services->total() ? 'No services on this page' : ($search !== '' ? 'No services match your search' : 'No services yet') }}</x-slot:title>
                @if($services->total())
                    <a href="{{ route('admin.services.index') }}">Back to the first page</a>
                @elseif($search === '')
                    <p>Start with the document residents ask for most, such as a barangay clearance.</p>
                    <a class="btn btn-primary" href="{{ route('admin.services.create') }}"><x-app-icon name="plus"/>New service</a>
                @endif
            </x-ui.empty-state>
        </div>
    @else
        <ul class="sv-grid list-unstyled" aria-label="Services">
            @foreach($cards as ['service' => $service, 'setup' => $setup])
                <li @class(['sv-card u-spot', 'is-ready' => $setup->ready(), 'is-off' => ! $service->is_active]) data-service-card data-reveal>
                    <header class="sv-card-head">
                        <span class="sv-card-icon" aria-hidden="true"><x-app-icon name="document"/></span>
                        <div class="min-w-0">
                            <h3 class="sv-card-title"><a href="{{ route('admin.services.edit', $service) }}">{{ $service->name }}</a></h3>
                            <p class="sv-card-fee"><x-app-icon name="cash"/>{{ \App\Support\ServiceFee::format($service->fee_amount, 'Fee setup required') }}@if($service->fee_amount !== null && (float) $service->fee_amount === 0.0) · Free of charge @endif</p>
                        </div>
                    </header>
                    <p class="sv-card-ready">
                        <x-ui.badge :tone="$service->is_active ? 'ok' : 'neutral'" :icon="$service->is_active ? 'check-circle' : 'ban'">{{ $service->is_active ? 'Active' : 'Inactive' }}</x-ui.badge>
                        <x-ui.badge :tone="$setup->ready() ? 'ok' : 'warn'" :icon="$setup->ready() ? 'check' : 'alert'" data-setup-readiness>{{ $setup->readinessLabel() }}</x-ui.badge>
                    </p>
                    @if($service->description)<p class="sv-card-text">{{ $service->description }}</p>@endif
                    <dl class="sv-card-facts">
                        <div><dt><x-app-icon name="upload"/>Requirements</dt><dd>{{ number_format($service->service_requirements_count) }}</dd></div>
                        <div><dt><x-app-icon name="inbox"/>Requests</dt><dd>{{ number_format($service->reservations_count) }}</dd></div>
                        <div><dt><x-app-icon name="document"/>Official File</dt><dd>{{ $service->documentTemplate?->format() ?? 'Not uploaded' }}</dd></div>
                        <div><dt><x-app-icon name="print"/>Certificate</dt><dd>{{ $setup->workflow() }}</dd></div>
                    </dl>
                    <footer class="sv-card-actions">
                        <a class="btn btn-sm {{ $setup->ready() ? 'btn-secondary' : 'btn-primary' }}" href="{{ route('admin.services.edit', $service) }}" aria-label="{{ $setup->ready() ? 'Edit' : 'Continue setup for' }} {{ $service->name }}"><x-app-icon name="{{ $setup->ready() ? 'edit' : 'arrow' }}"/>{{ $setup->ready() ? 'Edit' : 'Continue setup' }}</a>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-ghost dropdown-toggle" data-bs-toggle="dropdown" type="button" aria-expanded="false" aria-label="More actions for {{ $service->name }}">More</button>
                            <ul class="dropdown-menu dropdown-menu-end">
                                <li><a class="dropdown-item" href="{{ route('admin.services.requirements.index', $service) }}">Requirements</a></li>
                                <li><a class="dropdown-item" href="{{ route('admin.services.document-configuration.index', $service) }}">Configure document</a></li>
                                <li><a class="dropdown-item" href="{{ route('admin.services.certificates.index', $service) }}">Preview Blank Template</a></li>
                                @if($service->documentTemplate?->format() === 'PDF')
                                    <li><a class="dropdown-item" href="{{ route('admin.services.template.print', $service) }}">Print Blank Template</a></li>
                                    <li><a class="dropdown-item" href="{{ route('admin.services.template.download', $service) }}">Download Blank PDF</a></li>
                                @endif
                                <li><hr class="dropdown-divider"></li>
                                <li><form method="POST" action="{{ route('admin.services.status', $service) }}"
                                    @if($service->is_active) data-confirm="Deactivate {{ $service->name }}?" data-confirm-detail="Residents can no longer request it. Existing requests and records are kept." data-confirm-action="Deactivate"
                                    @elseif($setup->activationWarning()) data-confirm="Activate {{ $service->name }}?" data-confirm-detail="{{ $setup->activationWarning() }}" data-confirm-action="Activate anyway" data-confirm-tone="primary" @endif>
                                    @csrf @method('PATCH')
                                    <input type="hidden" name="is_active" value="{{ $service->is_active ? '0' : '1' }}">
                                    <button type="submit" class="dropdown-item" aria-label="{{ $service->is_active ? 'Deactivate' : 'Activate' }} {{ $service->name }}">{{ $service->is_active ? 'Deactivate' : 'Activate' }}</button>
                                </form></li>
                            </ul>
                        </div>
                    </footer>
                </li>
            @endforeach
            @if($search === '' && ! $setupFilter)
                <li class="sv-add" data-reveal><a href="{{ route('admin.services.create') }}"><span class="sv-add-icon" aria-hidden="true"><x-app-icon name="plus"/></span><b>Add another service</b><small>Name it, set the fee and upload its certificate.</small></a></li>
            @endif
        </ul>
        <div class="rv-pagination"><span class="app-note">Showing {{ $services->firstItem() }}–{{ $services->lastItem() }} of {{ $services->total() }} services</span>{{ $services->links('pagination.civic') }}</div>
    @endif
</section>
@endsection
