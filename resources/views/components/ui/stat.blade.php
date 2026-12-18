@props(['label', 'value', 'icon' => 'document', 'note' => '', 'formatted' => null, 'prefix' => '', 'decimals' => 0, 'compact' => false, 'href' => null])
{{--
    KPI card: icon at label, malaking number, hint. Ang "compact" ay naglalagay ng icon sa tile sa tabi ng
    label at number, para sa list pages. Kapag may "href", binubuksan ng buong card ang tugmang listahan.
    Kinukulayan ng tone-* class ang icon at sulok. Bumibilang pataas ang number isang beses kapag nakita
    (motion.js); laging final value ang text galing sa server.
--}}
<{{ $href ? 'a' : 'article' }} @if($href) href="{{ $href }}" @endif {{ $attributes->class(['ui-card ui-stat u-lift u-spot', 'is-compact' => $compact]) }} aria-label="{{ $label }}: {{ $formatted ?? number_format($value) }}{{ $href ? '. Open the list' : '' }}">
    @if($compact)<span class="ui-stat-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span>@endif
    <p class="ui-stat-label">@unless($compact)<x-app-icon :name="$icon"/>@endunless{{ $label }}</p>
    <p class="ui-stat-num"><span @if(is_numeric($value)) data-count="{{ $value }}" data-pre="{{ $prefix }}" data-dec="{{ $decimals }}" @endif>{{ $formatted ?? number_format($value) }}</span></p>
    @if($note !== '')<p class="ui-stat-foot">{{ $note }}</p>@endif
</{{ $href ? 'a' : 'article' }}>
