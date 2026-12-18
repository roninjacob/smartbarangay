@extends('errors::shell')
{{-- Iba pang problema sa server namin (502, 504 at iba pa), parehong itsura ng ibang error pages. --}}
@section('title', 'Not available right now')
@section('code', $exception->getStatusCode())
@section('icon')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>@endsection
@section('heading', 'SmartBarangay can’t answer right now')
@section('message')<p>This was not caused by anything you did. Please try again in a moment.</p><p class="hint">If it keeps happening, tell the barangay office what you were doing.</p>@endsection
