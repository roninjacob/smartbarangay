{{-- Preview page ng certificate ng request. --}}
@extends('layouts.authenticated')
@section('dashboard')
<a class="rv-back" href="{{ $backUrl }}"><x-app-icon name="chevron-left"/>Back to reservation details</a>
<x-ui.card class="builder-panel" :title="$reservation->service->name" :subtitle="$documentRole === 'admin' ? 'Review the personalized certificate. Finalizing saves this exact PDF without changing request status.' : 'Check your details. The barangay office prints and releases the certificate.'">
    <div class="builder-body">
        @if($errors->any())<div class="alert alert-danger" role="alert">{{ $errors->first() }}</div>@endif
        @if($previewNotice ?? null)
            <p class="alert alert-info" role="status">{{ $previewNotice }}</p>
        @elseif(!$artifact)
            <p class="alert alert-warning" role="alert">{{ $previewError ?? \App\Services\ReservationDocumentPreview::UNAVAILABLE }}</p>
        @else
            @if($documentRole === 'resident')<p class="alert alert-info" role="note"><strong>Preview only — not valid.</strong> Every page is marked. Get the official certificate at the barangay office.</p>@endif
            @if($artifact['issue_date'] ?? null)<p class="app-note">Document issue date for this preview · {{ $artifact['date_values']['document_date_full'] }}. Finalize on this Philippine date, or open and review a new preview. Age reflects the date the request was submitted.</p>@endif
            @include('admin.services.document-preview', ['preview' => ['kind' => 'pdf', 'url' => route($documentRole.'.reservations.document-preview.pdf', [$reservation, 'preview' => $artifact['token']])], 'previewHeading' => 'Personalized Certificate Preview'])
            @if($documentRole === 'admin' && ($finalizeBlock ?? null))
                <p class="app-note mt-3">Finalize: {{ $finalizeBlock }}@if($officialsUrl ?? null) <a href="{{ $officialsUrl }}">Open Barangay officials</a>@endif</p>
            @elseif($documentRole === 'admin' && $reservation->status->canPrepareDocument())
                <form method="POST" action="{{ route('admin.reservations.generated.store', $reservation) }}" class="mt-3" data-finalize-preview>
                    @csrf
                    <input type="hidden" name="preview_token" value="{{ $artifact['token'] }}">
                    <button type="submit" class="btn btn-primary" disabled data-finalize-button>Finalize Certificate</button>
                    <p class="app-note mt-2">Review every page before finalizing. This preview expires after 30 minutes. An expired or changed preview must be reviewed again.</p>
                </form>
            @endif
            <details class="mt-3"><summary>Recorded document information</summary><dl class="reservation-summary document-information-summary">@foreach($reservation->documentAnswers as $answer)<div><dt>{{ $answer->field_snapshot['label'] }}</dt><dd>{{ ($answer->field_snapshot['source'] === 'system' ? ($artifact['date_values'][$answer->field_snapshot['name']] ?? $answer->answer) : $answer->answer) ?? 'Not provided' }}</dd></div>@endforeach</dl></details>
        @endif
    </div>
</x-ui.card>
@endsection
