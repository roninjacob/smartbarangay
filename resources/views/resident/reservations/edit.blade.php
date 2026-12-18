{{-- Correct my request page ng resident. --}}
@extends('layouts.authenticated')
@section('breadcrumbs')<li><a href="{{ route('resident.reservations.index') }}">My Requests</a></li><li><a href="{{ route('resident.reservations.show', $reservation) }}">Request #{{ $reservation->id }}</a></li>@endsection
@section('dashboard')
{{--
    Inaayos ng resident ang Pending na request ($form: DetailFormPresenter, null kapag walang tanong ang
    service).
--}}
<a href="{{ route('resident.reservations.show', $reservation) }}" class="rv-back"><x-app-icon name="chevron-left"/>Back to request #{{ $reservation->id }}</a>
@error('correction')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
@error('details')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror

<div class="rr-correct">
    @if($officeMessage)
        <section class="rr-return" aria-labelledby="return-heading" data-return-message>
            <span class="rr-return-icon" aria-hidden="true"><x-app-icon name="mail"/></span>
            <div class="min-w-0"><h2 id="return-heading">What the office asked</h2><p>{{ $officeMessage }}</p></div>
        </section>
    @endif
    <form method="POST" action="{{ route('resident.reservations.update', $reservation) }}" enctype="multipart/form-data" autocomplete="off" data-unsaved="Request changes">
        @csrf @method('PUT')
        <input type="hidden" name="version" value="{{ $version }}">
        @if($form)
            <x-ui.card icon="account" title="From your profile" heading-id="profile-details-heading" data-reveal>
                <x-slot:actions><a class="btn btn-sm btn-secondary" href="{{ route('resident.profile.edit') }}"><x-app-icon name="edit"/>Edit profile</a></x-slot:actions>
                <dl class="rr-kv">@foreach($form->profile() as $field)<dt>{{ $field['label'] }}</dt><dd>{{ $field['shown'] }}@if($field['before'] !== null)<small class="d-block app-note">In your request now: {{ $field['before'] }}</small>@endif @error('details.'.$field['key'])<span class="text-danger d-block" role="alert">{{ $message }}</span>@enderror</dd>@endforeach</dl>
                <p class="app-note mt-3 mb-0">{{ $form->profileDiffers() ? 'Your profile changed. Saving updates your request too.' : 'If something is wrong, edit your profile first, then come back here.' }}</p>
            </x-ui.card>
            @if($form->answers() !== [])
                <x-ui.card icon="list" title="Your answers" heading-id="answers-heading" data-reveal><div class="rq-correct-fields">@include('reservations.detail-fields', ['fields' => $form->answers()])</div></x-ui.card>
            @endif
        @endif
        @if($reservation->requirementSnapshots->isNotEmpty())
            <x-ui.card icon="upload" title="Your files" heading-id="files-heading" subtitle="Choose a file only if you want to replace it." data-reveal>
                @error('attachments')<p class="text-danger" role="alert">{{ $message }}</p>@enderror
                <p class="visually-hidden" id="upload-help">PDF, JPG or PNG only, up to 5 MB per file. Private to you and the office.</p>
                <div class="rr-uploads">@foreach($reservation->requirementSnapshots as $requirement)@include('resident.reservations.upload-tile', ['sent' => $files[$requirement->id] ?? null])@endforeach</div>
            </x-ui.card>
        @endif
        <x-ui.action-bar><a class="btn btn-secondary" href="{{ route('resident.reservations.show', $reservation) }}">Cancel</a><button class="btn btn-primary btn-lg" type="submit" data-saving-label="Saving…"><x-app-icon name="check"/>Save changes</button></x-ui.action-bar>
    </form>
</div>
@endsection
