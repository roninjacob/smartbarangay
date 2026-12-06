@props(['message', 'title' => 'Done', 'tone' => 'success'])
{{-- Toast (mockup #toast): dark card, round icon, bold title, message, close button; it slides in and out
     (toast.js). Errors stay until closed and are announced at once; success hides after a few seconds. --}}
<div {{ $attributes->class(['ui-toast', 'is-'.$tone]) }} role="{{ $tone === 'error' ? 'alert' : 'status' }}" data-toast @if($tone === 'error') data-toast-persist @endif>
    <span class="ui-toast-icon" aria-hidden="true"><x-app-icon :name="$tone === 'error' ? 'exclaim' : 'check'"/></span>
    <div class="ui-toast-text"><b>{{ $title }}</b><small>{{ $message }}</small></div>
    <button type="button" class="ui-toast-close" data-toast-close aria-label="Close notification"><x-app-icon name="close"/></button>
</div>
