@props(['label', 'value', 'icon' => 'document', 'note' => '', 'formatted' => null, 'prefix' => '', 'decimals' => 0])
{{-- A KPI card (mockup .stat-card): icon and label, a big number, a hint. The number counts up once when it
     comes into view (motion.js); the server-rendered text is always the final value. --}}
<article {{ $attributes->class(['ui-card ui-stat u-lift']) }} aria-label="{{ $label }}: {{ $formatted ?? number_format($value) }}">
    <p class="ui-stat-label"><x-app-icon :name="$icon"/>{{ $label }}</p>
    <p class="ui-stat-num"><span @if(is_numeric($value)) data-count="{{ $value }}" data-pre="{{ $prefix }}" data-dec="{{ $decimals }}" @endif>{{ $formatted ?? number_format($value) }}</span></p>
    @if($note !== '')<p class="ui-stat-foot">{{ $note }}</p>@endif
</article>
