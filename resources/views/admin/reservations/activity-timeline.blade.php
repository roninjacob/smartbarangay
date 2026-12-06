<x-ui.card title="Reservation Activity" heading-id="activity-heading" subtitle="Oldest first · Philippine time. Only recorded activities are shown." class="rq-card" data-reveal>
    <x-slot:actions><a class="panel-link" href="{{ route('admin.reservation-logs.index', ['search' => '#'.$reservation->id]) }}">Activity Logs <x-app-icon name="arrow"/></a></x-slot:actions>
    @if($activities->isEmpty())
        <p class="app-note mb-0">No recorded activities are available.</p>
    @else
        <ol class="rv-timeline" aria-label="Reservation activity timeline">
            @foreach($activities as $activity)<li>@include('admin.reservations.activity-item')</li>@endforeach
        </ol>
    @endif
</x-ui.card>
