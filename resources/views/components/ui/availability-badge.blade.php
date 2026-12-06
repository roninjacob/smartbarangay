@props(['status', 'label' => null])
{{-- Availability of a date or session (App\Enums\AvailabilityStatus) with an icon and its label. --}}
@php($availabilityIcon = [
    'available' => 'check', 'few_left' => 'alert', 'full' => 'x-circle', 'closed' => 'ban',
    'past' => 'clock', 'not_open_yet' => 'clock', 'no_slots' => 'ban',
][$status->value] ?? 'status')
<span {{ $attributes->class(['ui-availability', 'is-'.$status->value]) }}><x-app-icon :name="$availabilityIcon"/>{{ $label ?? $status->label() }}</span>
