@props(['label', 'value', 'icon' => 'document', 'note' => '', 'formatted' => null, 'prefix' => '', 'decimals' => 0, 'compact' => false])
{{-- A KPI card (mockup .stat-card): icon and label, a big number, a hint. "compact" puts the icon in a tile beside
     the label and number, for list pages where the stats sit above a table. The number counts up once when it
     comes into view (motion.js); the server-rendered text is always the final value. --}}
<article {{ $attributes->class(['ui-card ui-stat u-lift', 'is-compact' => $compact]) }} aria-label="{{ $label }}: {{ $formatted ?? number_format($value) }}">
    @if($compact)<span class="ui-stat-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span>@endif
    <p class="ui-stat-label">@unless($compact)<x-app-icon :name="$icon"/>@endunless{{ $label }}</p>
    <p class="ui-stat-num"><span @if(is_numeric($value)) data-count="{{ $value }}" data-pre="{{ $prefix }}" data-dec="{{ $decimals }}" @endif>{{ $formatted ?? number_format($value) }}</span></p>
    @if($note !== '')<p class="ui-stat-foot">{{ $note }}</p>@endif
</article>
