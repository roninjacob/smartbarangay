{{-- Page ng final na certificate ng request. --}}
@extends('layouts.authenticated')
@section('dashboard')
<a class="rv-back" href="{{ $backUrl }}"><x-app-icon name="chevron-left"/>Back to reservation details</a>
<x-ui.card class="builder-panel" :title="$reservation->service->name" subtitle="The saved personalized certificate. Its recorded information stays unchanged after profile or template edits.">
    @if(\App\Services\DocumentSystemFields::ISSUE_POLICY === ($reservation->resident_snapshot['_document_issue_policy'] ?? null))<p class="app-note">Document issue date · {{ $reservation->document->generated_at->timezone('Asia/Manila')->format('F j, Y') }}</p>@endif
    @include('admin.services.document-preview')
</x-ui.card>
@endsection
