{{-- Page kapag hindi available ang certificate para i-print. --}}
@extends('layouts.authenticated')
@section('dashboard')
<x-ui.card title="Print link unavailable">
    <p role="alert">{{ $message }}</p>
    <a class="btn btn-primary" href="{{ route('admin.reservations.index') }}">Open Reservation Management</a>
</x-ui.card>
@endsection
