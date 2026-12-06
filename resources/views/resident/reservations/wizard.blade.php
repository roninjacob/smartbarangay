@extends('layouts.authenticated')
@section('dashboard')
<div class="rv-wizard reservation-wizard">
    {{-- Wizard progress (mockup .wiz): "Step 3 of 4", the step name and a bar; the full list stays for screen readers. --}}
    <nav class="rv-wizard-steps" aria-label="Reservation progress">
        @php($stepLabels = ['Choose service', 'Document information', 'Choose schedule', 'Confirm request'])
        <div class="rv-wizard-head" aria-hidden="true"><span>Step {{ $step }} of 4</span><span>{{ $stepLabels[$step - 1] }}</span></div>
        <div class="rv-wizard-progress" aria-hidden="true"><span style="width: {{ $step * 25 }}%"></span></div>
        <ol class="rv-wizard-list">
            @foreach($stepLabels as $label)
                <li class="{{ $loop->iteration === $step ? 'is-current' : ($loop->iteration < $step ? 'is-complete' : '') }}" @if($loop->iteration === $step) aria-current="step" @endif>
                    <span class="rv-wizard-num" aria-hidden="true">@if($loop->iteration < $step)<x-app-icon name="check"/>@else{{ $loop->iteration }}@endif</span>
                    <span class="rv-wizard-text">{{ $label }}@if($loop->iteration < $step)<span class="visually-hidden"> — completed</span>@endif</span>
                </li>
            @endforeach
        </ol>
    </nav>
    @if($errors->any())
        <div class="alert alert-danger" role="alert" tabindex="-1" data-validation-summary><strong>Please check your request.</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    <section class="ui-card rv-step-card" aria-labelledby="reservation-step-heading">
        <span class="visually-hidden">Step {{ $step }} of 4</span>
        @include('resident.reservations.step-'.$step)
    </section>
</div>
@endsection
