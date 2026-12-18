@if($services->isEmpty())
    <x-ui.empty-state title="No services available" icon="services"><p>There are no active services at the moment. Please contact the barangay office for assistance.</p></x-ui.empty-state>
    <x-ui.action-bar><a class="btn btn-secondary" href="{{ route('resident.home') }}">Back to Home</a></x-ui.action-bar>
@else
    <form method="POST" action="{{ route('resident.reservations.service') }}" data-wizard-pick>
        @csrf
        @if($services->count() >= \App\View\Presenters\ReservationWizardPresenter::SEARCH_FROM)
            <div class="rr-service-search" role="search">
                <label for="service-filter" class="visually-hidden">Search services</label>
                <x-app-icon name="search"/>
                <input id="service-filter" type="search" class="form-control" placeholder="Search services" autocomplete="off" data-service-filter="services-list" aria-describedby="service-filter-status">
                <p id="service-filter-status" class="visually-hidden" aria-live="polite" data-service-filter-status></p>
            </div>
        @endif
        <p class="rr-pick-error" id="pick-error" role="alert" hidden><x-app-icon name="info"/><span>Choose a service to continue.</span></p>
        <fieldset class="rr-services" id="services-list"><legend class="visually-hidden">Choose service</legend>
            @foreach($services as $option)
                @php($card = $wizard->service($option, ($activeRequests ?? [])[$option->id] ?? null))
                <x-ui.option-card name="service_id" :value="$option->id" :id="'service-'.$option->id" :required="true" :disabled="$card['blocked'] || $card['activeRequest']"
                    :checked="! $card['blocked'] && ! $card['activeRequest'] && (string) old('service_id', $draft['service_id'] ?? '') === (string) $option->id"
                    class="rr-service" data-service-card="{{ $card['search'] }}" data-pick="{{ $option->name }}" data-pick-note="{{ $card['fee'] }}" style="--card-i: {{ min($loop->index, 8) }}">
                    <span class="rr-service-top">
                        <x-certificate-art class="rr-service-art"/>
                        <span class="min-w-0">
                            <span class="rv-option-title">{{ $option->name }}</span>
                            <span class="rv-option-meta">
                                <span @class(['rr-fee', 'is-free' => $card['free'], 'is-muted' => $card['blocked']])>{{ $card['fee'] }}</span>
                                @if($card['activeRequest'])<span class="rv-badge is-muted">Active request</span>@endif
                            </span>
                        </span>
                    </span>
                    @if($option->description)<span class="rv-option-text">{{ $option->description }}</span>@endif
                    <span class="rr-needs"><x-app-icon name="bag"/><span><b>What you need:</b> {{ $card['needs'] }}</span></span>
                    @if($card['activeRequest'])<span class="rr-service-why">You already have <a href="{{ route('resident.reservations.show', $card['activeRequest']) }}">request #{{ $card['activeRequest'] }}</a> for this service.</span>@endif
                    @if($card['blocked'])<span class="rr-service-why">{{ $card['blocked'] }}</span>@endif
                </x-ui.option-card>
            @endforeach
        </fieldset>
        <p class="rr-no-match" data-service-no-match hidden>No service matches your search.</p>
        <x-ui.action-bar>
            <p class="rr-chosen" aria-live="polite" data-pick-line hidden><x-app-icon name="check-circle"/><span data-pick-text></span></p>
            <a href="{{ route('resident.home') }}" class="btn btn-secondary">Back to Home</a><button class="btn btn-primary btn-lg" type="submit">Continue <x-app-icon name="arrow"/></button>
        </x-ui.action-bar>
    </form>
@endif
