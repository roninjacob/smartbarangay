@extends('errors::shell')
@section('title', 'Page not found')
@section('code', '404')
@section('icon')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/><path d="M9 9.5a2 2 0 1 1 2.6 1.9c-.4.1-.6.5-.6.9v.2"/><path d="M11 15h.01"/></svg>@endsection
@section('heading', 'We can’t find that page')
@section('message')<p>The link may be old, or the address was typed wrong.</p><p class="hint">Check the address, or start again from the main page.</p>@endsection
