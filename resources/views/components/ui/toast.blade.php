@props(['message', 'title' => 'Done', 'tone' => 'success'])
{{--
    Toast: dark card, bilog na icon, bold na title, message at close button; pumapasok at lumalabas
    (toast.js). Nananatili ang errors hanggang isara at agad na ina-announce; nawawala ang success pagkatapos
    ng ilang segundo.
--}}
<div {{ $attributes->class(['ui-toast', 'is-'.$tone]) }} role="{{ $tone === 'error' ? 'alert' : 'status' }}" data-toast @if($tone === 'error') data-toast-persist @endif>
    <span class="ui-toast-icon" aria-hidden="true"><x-app-icon :name="$tone === 'error' ? 'exclaim' : 'check'"/></span>
    <div class="ui-toast-text"><b>{{ $title }}</b><small>{{ $message }}</small></div>
    <button type="button" class="ui-toast-close" data-toast-close aria-label="Close notification"><x-app-icon name="close"/></button>
</div>
