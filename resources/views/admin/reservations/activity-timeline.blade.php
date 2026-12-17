<x-ui.card icon="history" title="Reservation Activity" heading-id="activity-heading" subtitle="Oldest first · Philippine time. Only recorded activities are shown." class="rq-card" data-reveal>
    <x-slot:actions><a class="panel-link" href="{{ route('admin.activity-log.index', ['search' => '#'.$reservation->id]) }}">Activity log <x-app-icon name="arrow"/></a></x-slot:actions>
    @if($activities->isEmpty())
        <x-ui.nothing icon="history">No recorded activities are available.</x-ui.nothing>
    @else
        <ol class="rv-timeline" aria-label="Reservation activity timeline">
            @foreach($activities as $activity)
                <x-ui.timeline-item :title="$activity['title']" :icon="$detail->activityIcon($activity)" :tone="$detail->activityTone($activity)" :index="$loop->index" :current="$loop->last" current-label="Latest"
                    :time="$activity['timestamp']?->format('M j, Y, g:i:s A')" :datetime="$activity['timestamp']?->toIso8601String()">
                    <p class="rv-timeline-meta">{{ $activity['actor'] }}</p>
                    <p>{{ $activity['description'] }}</p>
                    @if($activity['qr_used'])<p><span class="rv-badge is-muted">QR marked Used</span></p>@endif
                    @if($activity['warning'])<p class="rv-note">{{ $activity['warning'] }}</p>@endif
                    @if($activity['note'])<details><summary>Processing note</summary><p class="rv-note">{{ $activity['note'] }}</p></details>@endif
                </x-ui.timeline-item>
            @endforeach
        </ol>
    @endif
</x-ui.card>
