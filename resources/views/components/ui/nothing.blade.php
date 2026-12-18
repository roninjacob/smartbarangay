@props(['icon' => 'calendar'])
{{--
    Isang linya kapag walang maipakita ang bahagi ng card. Ang buong empty na listahan ay x-ui.empty-state.
--}}
<p {{ $attributes->class(['ui-nothing']) }}><span class="ui-nothing-icon" aria-hidden="true"><x-app-icon :name="$icon"/></span><span>{{ $slot }}</span></p>
