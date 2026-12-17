{{-- Resident Home: requests by status as labelled bars (mockup horizontal bar language). --}}
@props(['statuses', 'counts', 'total'])
@php($largest = max(1, ...array_values($counts)))
<x-ui.card icon="chart" title="Requests by status" headingId="status-overview-heading" data-reveal>
    <x-slot:actions><span class="ui-badge tone-info">{{ number_format($total) }} total</span></x-slot:actions>
    <dl class="rh-bars">
        @foreach($statuses as $status)
            <div class="status-{{ $status->value }}" style="--bar: {{ round(100 * $counts[$status->value] / $largest, 2) }}%">
                <dt>{{ $status->label() }}</dt>
                <dd>{{ number_format($counts[$status->value]) }}</dd>
                <span class="rh-bar" aria-hidden="true"><span></span></span>
            </div>
        @endforeach
    </dl>
</x-ui.card>
