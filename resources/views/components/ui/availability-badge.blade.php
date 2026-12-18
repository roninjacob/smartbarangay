@props(['status', 'label' => null])
{{-- Availability ng petsa o session (App\Enums\AvailabilityStatus) na may icon at label. --}}
@php($availabilityIcon = [
    'available' => 'check', 'few_left' => 'exclaim', 'full' => 'minus-circle', 'closed' => 'lock',
    'past' => 'clock', 'not_open_yet' => 'clock', 'no_slots' => 'lock',
][$status->value] ?? 'status')
<span {{ $attributes->class(['ui-badge ui-availability', 'is-'.$status->value]) }}><x-app-icon :name="$availabilityIcon"/>{{ $label ?? $status->label() }}</span>
