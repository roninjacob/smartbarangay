@extends('errors::shell')
{{-- Every other problem with a request (405, 413 and so on), in the same look as the named pages. --}}
@section('title', 'Page not available')
@section('code', $exception->getStatusCode())
@section('icon')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10.3 3.9 2.4 18a2 2 0 0 0 1.7 3h15.8a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4"/><path d="M12 17h.01"/></svg>@endsection
@section('heading', 'This page can’t be opened that way')
@section('message')<p>The page is open only from its own button or form, or the file sent was too large.</p><p class="hint">Go back and try again, or start from the main page.</p>@endsection
