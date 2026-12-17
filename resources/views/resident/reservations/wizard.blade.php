@extends('layouts.authenticated')
@section('dashboard')
{{-- New request wizard (mockup .wiz): one header for the four steps — Service, Requirements, Schedule, Review —
     with "Step N of 4" and a bar on phones and the numbered steps on wider screens. Completed steps link back.
     Data: ReservationWizardPresenter; each step keeps its own forms, draft and validation. --}}
<div class="rv-wizard reservation-wizard">
    <nav class="rr-wiz" aria-label="Reservation progress" data-wizard-step="{{ $wizard->step() }}">
        <div class="rr-wiz-head" aria-hidden="true"><span>Step {{ $wizard->step() }} of {{ $wizard->total() }}</span><span>{{ $wizard->label() }}</span></div>
        <div class="rr-wiz-bar is-step-{{ $wizard->step() }}" aria-hidden="true"><i></i></div>
        <ol class="rr-wiz-steps">
            @foreach($wizard->steps() as $item)
                <li class="is-{{ $item['state'] }}" @if($item['state'] === 'current') aria-current="step" @endif>
                    @if($item['url'])<a href="{{ $item['url'] }}">@endif
                    <span class="rr-wiz-num" aria-hidden="true">@if($item['state'] === 'done')<x-app-icon name="check"/>@else{{ $item['number'] }}@endif</span>
                    <span class="rr-wiz-label">{{ $item['label'] }}@if($item['state'] === 'done')<span class="visually-hidden"> — completed</span>@endif</span>
                    @if($item['url'])</a>@endif
                </li>
            @endforeach
        </ol>
    </nav>
    @if($errors->any())
        <div class="alert alert-danger" role="alert" tabindex="-1" data-validation-summary><strong>Please check your request.</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @if($note = $wizard->bookAgainNote())<p class="rc-info is-card" data-book-again-note><span class="app-avatar" aria-hidden="true"><x-app-icon name="refresh"/></span><span><b>Booking again.</b> {{ $note }}</span></p>@endif
    <section class="ui-card rv-step-card" aria-labelledby="reservation-step-heading">
        <span class="visually-hidden">Step {{ $step }} of 4</span>
        @include('resident.reservations.step-'.$step)
    </section>
</div>
@endsection
