@props(['status'])
{{-- A reservation status (mockup .badge .st-*): the enum label, its mockup icon and colour, never colour alone. --}}
@php($statusIcon = [
    'pending' => 'clock', 'under_review' => 'search', 'approved' => 'check', 'ready_for_pickup' => 'bag',
    'completed' => 'check-circle', 'rejected' => 'close', 'cancelled' => 'ban',
][$status->value] ?? 'status')
<span {{ $attributes->class(['ui-badge reservation-status ui-status-badge', 'status-'.$status->value]) }}><x-app-icon :name="$statusIcon"/>{{ $status->label() }}</span>
