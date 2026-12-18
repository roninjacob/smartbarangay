@extends('layouts.authenticated')
@section('breadcrumbs')@if($batch)<li><a href="{{ route('admin.print-queue.index') }}">Print today</a></li>@elseif($artifact['reservation_id'])<li><a href="{{ route('admin.reservations.index') }}">Requests</a></li>@else<li><a href="{{ route('admin.services.index') }}">Services &amp; documents</a></li>@endif @endsection
@section('dashboard')
{{--
    Print view sa loob ng admin shell. Tinatago ng print CSS (setup.css) ang shell at controls, kaya
    certificate pages lang ang napi-print, bawat isa sa sariling paper size.
--}}
<div class="unified-certificate-print">
    <x-ui.card class="certificate-print-controls" :title="$artifact['service']" :subtitle="$subtitle">
        <x-slot:actions>
            <a class="btn btn-secondary" href="{{ $backUrl }}"><x-app-icon name="chevron-left"/>Back</a>
            <button class="btn btn-primary" type="button" disabled data-certificate-browser-print><x-app-icon name="print"/>Print</button>
        </x-slot:actions>
        @if(session('printProblems'))<div class="alert alert-warning" role="alert"><strong>Not printed:</strong><ul class="mb-0">@foreach(session('printProblems') as $problem)<li>{{ $problem }}</li>@endforeach</ul></div>@endif
        @if(session('printLeft'))<p class="alert alert-info" role="status">{{ session('printLeft') }} more to print. Go back and choose Print all again.</p>@endif
        <ul class="sv-print-tips">
            <li data-print-paper-summary role="status">Detecting PDF paper sizes…</li>
            <li>Load matching paper and check the printer preview. Choose Actual size / 100% and turn off browser headers and footers.</li>
            <li>Legal (8.5 × 14 in) differs from Long / Folio (8.5 × 13 in). Your printer controls the final paper and scaling settings.</li>
            <li>Printing does not change request status. This print view is available for {{ $batch ? 30 : 10 }} minutes.</li>
        </ul>
    </x-ui.card>
    <x-ui.card>
        @include('admin.services.document-preview', ['previewHeading' => $batch ? 'Preview all certificates' : ($artifact['reservation_id'] ? 'Preview Generated Document' : 'Preview Blank Template')])
    </x-ui.card>
</div>
@endsection
