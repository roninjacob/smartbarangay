@props(['active'])
<x-ui.badge :tone="$active ? 'completed' : 'cancelled'" :icon="$active ? 'check-circle' : 'ban'" {{ $attributes->class(['account-status']) }}>{{ $active ? 'Active' : 'Inactive' }}</x-ui.badge>
