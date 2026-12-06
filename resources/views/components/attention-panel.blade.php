{{-- "Needs your attention" card (mockup screen 1): attention items in a grid, built from AttentionItem rows.
     With no items it shows $empty, or nothing when $empty is null. --}}
@props(['items', 'empty' => null, 'heading' => 'Needs your attention', 'subtitle' => null])
@if(count($items) > 0 || $empty !== null)
    <section {{ $attributes->class(['ui-card', 'sb-attention']) }} aria-labelledby="attention-heading" data-attention-panel>
        <header class="ui-card-head">
            <div class="min-w-0">
                <h2 class="ui-card-title" id="attention-heading">{{ $heading }}</h2>
                @if($subtitle && count($items) > 0)<p class="ui-card-sub">{{ $subtitle }}</p>@endif
            </div>
        </header>
        @if(count($items) > 0)
            <ul class="sb-attention-grid">
                @foreach($items as $item)
                    <li><x-ui.notice class="u-lift" :severity="$item->severity" :icon="$item->icon" :title="$item->label" :count="$item->showCount ? $item->count : null" :reason="$item->reason" :href="$item->url" :action="$item->action" data-attention-item="{{ $item->key }}"/></li>
                @endforeach
            </ul>
        @else
            <x-ui.notice class="is-compact" severity="success" icon="check" :title="$empty" data-attention-empty/>
        @endif
    </section>
@endif
