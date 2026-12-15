<x-ui.card icon="history" title="Reservation Activity" heading-id="activity-heading" subtitle="Oldest first · Philippine time. Only recorded activities are shown." class="rq-card" data-reveal>
    <x-slot:actions><a class="panel-link" href="{{ route('admin.activity-log.index', ['search' => '#'.$reservation->id]) }}">Activity log <x-app-icon name="arrow"/></a></x-slot:actions>
    @if($activities->isEmpty())
        <x-ui.nothing icon="history">No recorded activities are available.</x-ui.nothing>
    @else
        <ol class="rv-timeline" aria-label="Reservation activity timeline">
            @foreach($activities as $activity)<li class="tone-{{ $detail->activityTone($activity) }}" style="--tl-i: {{ $loop->index }}">@include('admin.reservations.activity-item')</li>@endforeach
        </ol>
    @endif
</x-ui.card>
