@props(['status'])
{{-- A reservation status (mockup .badge .st-*): the enum label, its mockup icon and colour, never colour alone. --}}
<span {{ $attributes->class(['ui-badge reservation-status ui-status-badge', 'status-'.$status->value]) }}><x-app-icon :name="$status->icon()"/>{{ $status->label() }}</span>
