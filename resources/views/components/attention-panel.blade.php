{{-- "Needs your attention" list built from AttentionItem rows. With no items it shows $empty, or nothing when $empty is null. --}}
@props(['items', 'empty' => null, 'heading' => 'Needs your attention'])
@if(count($items) > 0 || $empty !== null)
    <section {{ $attributes->class(['dashboard-panel', 'sb-attention']) }} aria-labelledby="attention-heading" data-attention-panel>
        <div class="dashboard-panel-heading"><h2 id="attention-heading"><span class="panel-icon is-gold" aria-hidden="true"><x-app-icon name="bell"/></span>{{ $heading }}</h2></div>
        @if(count($items) > 0)
            <ul class="sb-attention-list list-unstyled mb-0">
                @foreach($items as $item)
                    <li><x-ui.notice :severity="$item->severity" :icon="$item->icon" :title="$item->label" :count="$item->showCount ? $item->count : null" :reason="$item->reason" :href="$item->url" :action="$item->action" data-attention-item="{{ $item->key }}"/></li>
                @endforeach
            </ul>
        @else
            <x-ui.notice severity="success" icon="check" :title="$empty" data-attention-empty/>
        @endif
    </section>
@endif
