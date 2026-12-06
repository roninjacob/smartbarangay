@props(['message', 'routine' => false])
{{-- Flash message after a redirect. A "routine" message (profile, preferences) becomes a dismissible toast
     through civic-interactions.js; others stay inline. Live notification toasts use the same .ui-toast look. --}}
<div {{ $attributes->class(['alert alert-success civic-feedback ui-flash']) }} role="status" @if($routine) data-routine-toast @endif><x-app-icon name="check"/><span>{{ $message }}</span></div>
