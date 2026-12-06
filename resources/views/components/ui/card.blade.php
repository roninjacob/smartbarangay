@props(['title' => null, 'subtitle' => null, 'headingLevel' => 2, 'padded' => true])
{{-- Surface card (radius 22, soft shadow). Optional heading row with an "actions" slot on the right. --}}
<section {{ $attributes->class(['ui-card', 'is-flush' => ! $padded]) }}>
    @if($title || isset($actions))
        <header class="ui-card-head">
            <div class="min-w-0">
                @if($title)<h{{ $headingLevel }} class="ui-card-title">{{ $title }}</h{{ $headingLevel }}>@endif
                @if($subtitle)<p class="ui-card-sub">{{ $subtitle }}</p>@endif
            </div>
            @isset($actions)<div class="ui-card-actions">{{ $actions }}</div>@endisset
        </header>
    @endif
    {{ $slot }}
</section>
