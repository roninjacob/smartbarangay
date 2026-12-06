@props(['status'])
{{-- A reservation status: the enum label, an icon and the status colour, so it never relies on colour alone. --}}
@php($statusIcon = [
    'pending' => 'clock', 'under_review' => 'search', 'approved' => 'check', 'ready_for_pickup' => 'inbox',
    'completed' => 'check-circle', 'rejected' => 'x-circle', 'cancelled' => 'ban',
][$status->value] ?? 'status')
<span {{ $attributes->class(['reservation-status', 'ui-status-badge', 'status-'.$status->value]) }}><x-app-icon :name="$statusIcon"/>{{ $status->label() }}</span>
