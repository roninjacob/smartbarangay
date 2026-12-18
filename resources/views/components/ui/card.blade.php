@props(['title' => null, 'subtitle' => null, 'headingLevel' => 2, 'headingId' => null, 'padded' => true, 'icon' => null])
{{--
    Surface card na may optional na heading row (.card-head) at "actions" slot sa kanan. Ang "icon" ay
    naglalagay ng blue-and-gold tile sa tabi ng heading. Kapag may headingId, iyon ang id ng heading at label
    ng card.
--}}
<section {{ $attributes->class(['ui-card', 'u-spot', 'is-flush' => ! $padded])->merge($headingId ? ['aria-labelledby' => $headingId] : []) }}>
    @php($hasActions = isset($actions) && $actions->isNotEmpty())
    @if($title || $hasActions)
        <header class="ui-card-head">
            <div class="ui-card-heading">
                @if($icon)<span class="ui-card-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span>@endif
                <div class="min-w-0">
                    @if($title)<h{{ $headingLevel }} @if($headingId) id="{{ $headingId }}" @endif class="ui-card-title">{{ $title }}</h{{ $headingLevel }}>@endif
                    @if($subtitle)<p class="ui-card-sub">{{ $subtitle }}</p>@endif
                </div>
            </div>
            @if($hasActions)<div class="ui-card-actions">{{ $actions }}</div>@endif
        </header>
    @endif
    {{ $slot }}
</section>
