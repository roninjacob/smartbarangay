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
            <x-sea-scene layer="back"/>
            <span class="rr-wiz-boat" aria-hidden="true"><x-sailboat/></span>
            <x-sea-scene layer="front"/>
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
