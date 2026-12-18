@props(['status'])
{{-- Status ng reservation: label ng enum, icon at kulay nito, hindi kulay lang. --}}
<span {{ $attributes->class(['ui-badge reservation-status ui-status-badge', 'status-'.$status->value]) }}><x-app-icon :name="$status->icon()"/>{{ $status->label() }}</span>
