{{-- Resident Home: pinakabagong requests bilang maliliit na rows. --}}
@props(['reservations'])
<x-ui.card icon="document" title="Recent requests" headingId="recent-reservations-heading" data-reveal>
    <x-slot:actions><a class="btn btn-ghost" href="{{ route('resident.reservations.index') }}">View all<x-app-icon name="arrow"/></a></x-slot:actions>
    @if($reservations->isEmpty())
        <x-ui.empty-state title="No reservations yet" illustration="documents">
            <p>Your document requests will show up here.</p>
            @if(auth()->user()->canSubmitReservations())
                <a class="btn btn-secondary" href="{{ route('resident.reservations.create') }}"><x-app-icon name="plus"/>New request</a>
            @endif
        </x-ui.empty-state>
    @else
        <ul class="rh-list">
            @foreach($reservations as $reservation)
                <li>
                    <a class="rh-row" href="{{ route('resident.reservations.show', $reservation) }}" aria-label="View request #{{ $reservation->id }}: {{ $reservation->service->name }}, {{ $reservation->status->label() }}">
                        <time class="rh-calendar" datetime="{{ $reservation->appointment->date->toDateString() }}">
                            <span>{{ $reservation->appointment->date->format('M') }}</span>
                            {{ $reservation->appointment->date->format('j') }}
                            <small>{{ $reservation->appointment->date->format('Y') }}</small>
                        </time>
                        <span class="rh-summary">
                            <small>Request #{{ $reservation->id }}</small>
                            <b>{{ $reservation->service->name }}</b>
                            <small><x-app-icon name="clock"/>{{ $reservation->appointment_time_range }}</small>
                        </span>
                        <x-ui.status-badge :status="$reservation->status"/>
                    </a>
                </li>
            @endforeach
        </ul>
    @endif
</x-ui.card>
