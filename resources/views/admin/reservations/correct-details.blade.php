{{-- Page ng Correct details ni admin. --}}
@extends('layouts.authenticated')
@section('breadcrumbs')<li><a href="{{ route('admin.reservations.index') }}">Requests</a></li><li><a href="{{ route('admin.reservations.show', $reservation) }}">Request #{{ $reservation->id }}</a></li>@endsection
@section('dashboard')
{{--
    "Correct details" ($form: DetailFormPresenter). Kapag sine-save, nagiging void ang lumang certificate at
    may bago sa iisang step.
--}}
<a href="{{ route('admin.reservations.show', $reservation) }}" class="rv-back"><x-app-icon name="chevron-left"/>Back to request #{{ $reservation->id }}</a>
@error('correction')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
@error('details')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror
@error('document')<div class="alert alert-danger" role="alert">{{ $message }}</div>@enderror

<div class="rq-correct">
    <x-ui.card icon="edit" title="What is printed" heading-id="details-heading" :subtitle="$reservation->service->name.' · Request #'.$reservation->id" data-reveal>
        <x-slot:actions>
            @if($fromProfile)<a class="btn btn-sm btn-ghost" href="{{ route('admin.reservations.details.edit', $reservation) }}"><x-app-icon name="refresh"/>Show saved details</a>
            @else<a class="btn btn-sm btn-secondary" href="{{ route('admin.reservations.details.edit', ['reservation' => $reservation, 'from' => 'profile']) }}" data-use-profile><x-app-icon name="account"/>Use current profile</a>@endif
        </x-slot:actions>
        @if($fromProfile)
            <p class="alert alert-info" role="status">{{ $form->profileDiffers() ? 'Filled in from the resident’s profile. Check it, then save.' : 'The profile has the same details. Nothing is different.' }}</p>
        @endif
        <form method="POST" action="{{ route('admin.reservations.details.update', $reservation) }}" autocomplete="off" data-unsaved="Corrected details">
            @csrf @method('PUT')
            <input type="hidden" name="version" value="{{ $version }}">
            <div class="rq-correct-fields">@include('reservations.detail-fields', ['fields' => $form->rows()])</div>
            <div class="rr-question mt-3">
                <label class="form-label" for="correction-reason">Why is it corrected? <span class="rv-tag is-required">Required</span></label>
                <input class="form-control @error('correction_reason') is-invalid @enderror" id="correction-reason" name="correction_reason" value="{{ is_string(old('correction_reason')) ? old('correction_reason') : '' }}" minlength="5" maxlength="500" required aria-describedby="correction-reason-help">
                @error('correction_reason')<p class="invalid-feedback d-block" role="alert">{{ $message }}</p>@enderror
                <p class="form-text mb-0" id="correction-reason-help">For Admin only. The old and new details are kept in the Activity log.</p>
            </div>
            <p class="rq-correct-effect"><x-app-icon name="info"/><span>{{ $replaces ? 'The old certificate becomes void and a new one is made with today’s date. There is no new fee. The resident is told.' : 'The certificate will use these details. There is no new fee. The resident is told.' }}</span></p>
            <x-ui.action-bar><a class="btn btn-secondary" href="{{ route('admin.reservations.show', $reservation) }}">Cancel</a><button class="btn btn-primary" type="submit" data-saving-label="Saving…"><x-app-icon name="check"/>Save correction</button></x-ui.action-bar>
        </form>
    </x-ui.card>

    @if($canReprint)
        <x-ui.card icon="print" title="Reprint without changes" heading-id="reprint-heading" subtitle="For a new official, or a damaged or missing certificate." data-reveal>
            <form method="POST" action="{{ route('admin.reservations.certificate.replace', $reservation) }}" data-confirm="Make a new certificate?"
                data-confirm-detail="The old certificate becomes void. The new one has the same details and today’s date." data-confirm-action="Make new certificate" data-confirm-tone="primary">
                @csrf
                <label class="form-label" for="reprint-reason">Reason</label>
                <input class="form-control @error('reprint_reason') is-invalid @enderror" id="reprint-reason" name="reprint_reason" value="{{ is_string(old('reprint_reason')) ? old('reprint_reason') : '' }}" minlength="5" maxlength="500" required>
                @error('reprint_reason')<p class="invalid-feedback d-block" role="alert">{{ $message }}</p>@enderror
                <button class="btn btn-secondary mt-3" type="submit"><x-app-icon name="refresh"/>Make a new copy</button>
            </form>
        </x-ui.card>
    @endif
</div>
@endsection
