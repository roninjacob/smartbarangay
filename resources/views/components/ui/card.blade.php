@props(['title' => null, 'subtitle' => null, 'headingLevel' => 2, 'headingId' => null, 'padded' => true])
{{-- Surface card (mockup .card: radius 22, soft shadow, 24/26 padding) with an optional heading row
     (.card-head) and an "actions" slot on the right. With headingId the heading gets that id and labels the card. --}}
<section {{ $attributes->class(['ui-card', 'is-flush' => ! $padded])->merge($headingId ? ['aria-labelledby' => $headingId] : []) }}>
    @php($hasActions = isset($actions) && $actions->isNotEmpty())
    @if($title || $hasActions)
        <header class="ui-card-head">
            <div class="min-w-0">
                @if($title)<h{{ $headingLevel }} @if($headingId) id="{{ $headingId }}" @endif class="ui-card-title">{{ $title }}</h{{ $headingLevel }}>@endif
                @if($subtitle)<p class="ui-card-sub">{{ $subtitle }}</p>@endif
            </div>
            @if($hasActions)<div class="ui-card-actions">{{ $actions }}</div>@endif
        </header>
    @endif
    {{ $slot }}
</section>
