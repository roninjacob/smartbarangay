@extends('layouts.authenticated')
@section('dashboard')
{{-- New request wizard: a boat sails past the four stops (Service, Requirements, Schedule, Review) in the banner, which
     also asks the question of the step. Completed stops link back. Beside steps 1 and 2 stands what was chosen so far.
     Data: ReservationWizardPresenter; each step keeps its own forms, draft and validation. --}}
@php($hasForm = isset($documentTemplate))
<div class="rv-wizard reservation-wizard" data-wizard>
    <header class="rr-voyage scene-sky" aria-labelledby="reservation-step-heading" data-ambient data-reveal>
        <x-ui.sky-light class="rr-voyage-sky"/>
        <div class="rp-hero-text">
            <p class="rp-eyebrow"><x-app-icon :name="$wizard->icon()"/>Step {{ $wizard->step() }} of {{ $wizard->total() }}</p>
            <h2 class="rp-title" id="reservation-step-heading">{{ $wizard->heading($hasForm) }}</h2>
            <p class="rp-explain">{{ $wizard->lead(($service ?? null)?->name) }}</p>
        </div>
        <nav class="rr-wiz" aria-label="Reservation progress" data-wizard-step="{{ $wizard->step() }}" style="--step: {{ $wizard->step() }}">
            {{-- From back to front: the hills of Calayo, the far waves, the boat, then the near waves over its hull. --}}
            <svg class="rr-wiz-scene is-back" viewBox="0 0 2400 190" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
                {{-- The second half mirrors the first, so a very wide screen keeps the same size of hills and waves. --}}
                <path class="far-hills" d="M0 96 130 40l95 34 120-58 140 62 110-34 130 50 120-62 135 50 100-30 120 48v94H0Z"/><path class="far-hills" transform="matrix(-1 0 0 1 2400 0)" d="M0 96 130 40l95 34 120-58 140 62 110-34 130 50 120-62 135 50 100-30 120 48v94H0Z"/>
                <path class="near-hills" d="M0 104 90 76l130 24 150-38 160 42 170-26 140 24 130-34 120 30 110-14v106H0Z"/><path class="near-hills" transform="matrix(-1 0 0 1 2400 0)" d="M0 104 90 76l130 24 150-38 160 42 170-26 140 24 130-34 120 30 110-14v106H0Z"/>
                <path class="sky-day gulls" transform="translate(600 0)" d="M770 26q7-8 13 0 6-8 13 0M812 44q5-6 10 0 5-6 10 0M690 48q5-6 10 0 5-6 10 0"/>
                <path class="waves is-far" d="M-200 84q25-13 50 0{{ str_repeat('t50 0', 56) }}V190H-200Z"/>
            </svg>
            <span class="rr-wiz-boat" aria-hidden="true"><svg viewBox="0 0 64 60" focusable="false"><g class="boat"><path d="M32 4v40" class="mast"/><path d="M32 4h11l-3 3 3 3H32Z" class="flag"/><path d="M35 13 57 41H35Z" class="sail"/><path d="M29 17v24H11Z" class="jib"/><path d="M5 44h54l-9 13H14Z" class="hull"/><path d="M7.500 47.500h49" class="stripe"/></g></svg></span>
            <svg class="rr-wiz-scene is-front" viewBox="0 0 2400 190" preserveAspectRatio="xMidYMax slice" aria-hidden="true" focusable="false">
                <path class="waves" d="M-200 92q25-14 50 0{{ str_repeat('t50 0', 56) }}V190H-200Z"/>
                <path class="waves is-foam" d="M-200 92q25-14 50 0{{ str_repeat('t50 0', 56) }}"/>
            </svg>
            <ol class="rr-wiz-steps">
                @foreach($wizard->steps() as $item)
                    <li class="is-{{ $item['state'] }}" @if($item['state'] === 'current') aria-current="step" @endif>
                        @if($item['url'])<a href="{{ $item['url'] }}">@else<span class="rr-wiz-stop">@endif
                        <span class="rr-wiz-num" aria-hidden="true"><x-app-icon :name="$item['state'] === 'done' ? 'check' : $item['icon']"/></span>
                        <span class="rr-wiz-label">{{ $item['label'] }}@if($item['state'] === 'done')<span class="visually-hidden"> — completed</span>@endif</span>
                        @if($item['url'])</a>@else</span>@endif
                    </li>
                @endforeach
            </ol>
        </nav>
    </header>
    @if($errors->any())
        <div class="alert alert-danger" role="alert" tabindex="-1" data-validation-summary><strong>Please check your request.</strong><ul class="mb-0 mt-1">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
    @endif
    @if($note = $wizard->bookAgainNote())<p class="rc-info is-card" data-book-again-note><span class="app-avatar" aria-hidden="true"><x-app-icon name="refresh"/></span><span><b>Booking again.</b> {{ $note }}</span></p>@endif
    <div @class(['rr-wiz-body', 'has-aside' => $wizard->showsSummary()])>
        <section class="ui-card rv-step-card" aria-labelledby="reservation-step-heading">
            @include('resident.reservations.step-'.$step)
        </section>
        @if($wizard->showsSummary())@include('resident.reservations.wizard-summary')@endif
    </div>
</div>
@endsection
