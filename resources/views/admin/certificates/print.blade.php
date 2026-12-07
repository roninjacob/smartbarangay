@extends('layouts.authenticated')
@section('breadcrumbs')@if($artifact['reservation_id'])<li><a href="{{ route('admin.reservations.index') }}">Requests</a></li>@else<li><a href="{{ route('admin.services.index') }}">Services &amp; documents</a></li>@endif @endsection
@section('dashboard')
{{-- Print view inside the admin shell. Print CSS (setup.css) hides the shell and these controls, so only the
     certificate pages print, each on its own paper size. --}}
<div class="unified-certificate-print">
    <x-ui.card class="certificate-print-controls" :title="$artifact['service']" :subtitle="$artifact['reservation_id'] ? 'Request #'.$artifact['reservation_id'].' · Barangay Calayo · Nasugbu, Batangas' : 'Blank copy · Barangay Calayo · Nasugbu, Batangas'">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ $artifact['reservation_id'] ? route('admin.reservations.show', $artifact['reservation_id']) : route('admin.services.certificates.index', $artifact['service_id']) }}"><x-app-icon name="chevron-left"/>Back</a>
            <button class="btn btn-primary" type="button" disabled data-certificate-browser-print><x-app-icon name="print"/>Print</button>
        </x-slot:actions>
        <ul class="sv-print-tips">
            <li data-print-paper-summary role="status">Detecting PDF paper sizes…</li>
            <li>Load matching paper and check the printer preview. Choose Actual size / 100% and turn off browser headers and footers.</li>
            <li>Legal (8.5 × 14 in) differs from Long / Folio (8.5 × 13 in). Your printer controls the final paper and scaling settings.</li>
            <li>Printing does not change request status. This print view is available for 10 minutes.</li>
        </ul>
    </x-ui.card>
    <x-ui.card>
        @include('admin.services.document-preview', ['previewHeading' => $artifact['reservation_id'] ? 'Preview Generated Document' : 'Preview Blank Template'])
    </x-ui.card>
</div>
@endsection
