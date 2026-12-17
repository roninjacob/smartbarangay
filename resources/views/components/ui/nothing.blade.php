@props(['icon' => 'calendar'])
{{-- One calm line where a part of a card has nothing to show yet. A whole empty list uses x-ui.empty-state. --}}
<p {{ $attributes->class(['ui-nothing']) }}><span class="ui-nothing-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span><span>{{ $slot }}</span></p>
