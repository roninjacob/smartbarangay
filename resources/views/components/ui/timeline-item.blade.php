@props(['title', 'icon' => 'history', 'tone' => null, 'index' => 0, 'current' => false, 'currentLabel' => 'Current', 'time' => null, 'datetime' => null])
{{--
    Isang row ng history list (.rv-timeline). Ang pinakabagong event lang ang current: may kulay ng status,
    "Current" badge at pulse. Plain ang lahat ng mas luma, anuman ang order ng listahan. Nasa slot ang
    details.
--}}
<li {{ $attributes->class(['is-current' => $current, 'tone-'.$tone => $current && $tone]) }} style="--tl-i: {{ $index }}" @if($current) aria-current="true" @endif>
    <span class="rv-timeline-dot" aria-hidden="true"><x-app-icon :name="$icon"/></span>
    <div class="rv-timeline-head">
        <h3>{{ $title }}@if($current) <span class="rv-timeline-badge">{{ $currentLabel }}</span>@endif</h3>
        @if($time)<time datetime="{{ $datetime }}">{{ $time }}</time>@else<span class="rv-timeline-meta">Time not recorded</span>@endif
    </div>
    {{ $slot }}
</li>
