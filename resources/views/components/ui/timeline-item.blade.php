@props(['title', 'icon' => 'history', 'tone' => null, 'index' => 0, 'current' => false, 'currentLabel' => 'Current', 'time' => null, 'datetime' => null])
{{-- One row of a history list (.rv-timeline). Only the newest event passes current: it gets its status colour, the
     "Current" badge and the pulse. Every older row stays plain, whatever the order of the list. The slot holds the details. --}}
<li {{ $attributes->class(['is-current' => $current, 'tone-'.$tone => $current && $tone]) }} style="--tl-i: {{ $index }}" @if($current) aria-current="true" @endif>
    <span class="rv-timeline-dot" aria-hidden="true"><x-app-icon :name="$icon"/></span>
    <div class="rv-timeline-head">
        <h3>{{ $title }}@if($current) <span class="rv-timeline-badge">{{ $currentLabel }}</span>@endif</h3>
        @if($time)<time datetime="{{ $datetime }}">{{ $time }}</time>@else<span class="rv-timeline-meta">Time not recorded</span>@endif
    </div>
    {{ $slot }}
</li>
