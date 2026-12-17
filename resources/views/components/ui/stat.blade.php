@props(['label', 'value', 'icon' => 'document', 'note' => '', 'formatted' => null, 'prefix' => '', 'decimals' => 0, 'compact' => false, 'href' => null])
{{-- A KPI card (mockup .stat-card): icon and label, a big number, a hint. "compact" puts the icon in a tile beside
     the label and number, for list pages where the stats sit above a table. With "href" the whole card opens the
     matching list. A tone-* class colours the icon and the corner. The number counts up once when it comes into
     view (motion.js); the server-rendered text is always the final value. --}}
<{{ $href ? 'a' : 'article' }} @if($href) href="{{ $href }}" @endif {{ $attributes->class(['ui-card ui-stat u-lift u-spot', 'is-compact' => $compact]) }} aria-label="{{ $label }}: {{ $formatted ?? number_format($value) }}{{ $href ? '. Open the list' : '' }}">
    @if($compact)<span class="ui-stat-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span>@endif
    <p class="ui-stat-label">@unless($compact)<x-app-icon :name="$icon"/>@endunless{{ $label }}</p>
    <p class="ui-stat-num"><span @if(is_numeric($value)) data-count="{{ $value }}" data-pre="{{ $prefix }}" data-dec="{{ $decimals }}" @endif>{{ $formatted ?? number_format($value) }}</span></p>
    @if($note !== '')<p class="ui-stat-foot">{{ $note }}</p>@endif
</{{ $href ? 'a' : 'article' }}>
