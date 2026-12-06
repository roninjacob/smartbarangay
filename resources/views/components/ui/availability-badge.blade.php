@props(['status', 'label' => null])
{{-- Availability of a date or session (App\Enums\AvailabilityStatus, mockup .badge .av-*) with its icon and label. --}}
@php($availabilityIcon = [
    'available' => 'check', 'few_left' => 'exclaim', 'full' => 'minus-circle', 'closed' => 'lock',
    'past' => 'clock', 'not_open_yet' => 'clock', 'no_slots' => 'lock',
][$status->value] ?? 'status')
<span {{ $attributes->class(['ui-badge ui-availability', 'is-'.$status->value]) }}><x-app-icon :name="$availabilityIcon"/>{{ $label ?? $status->label() }}</span>
