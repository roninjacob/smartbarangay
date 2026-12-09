@extends('errors::shell')
@section('title', 'Page expired')
@section('code', '419')
@section('icon')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7"/><path d="M21 4v5h-5"/><path d="M12 8v4l2.5 2"/></svg>@endsection
@section('heading', 'This page expired — refresh and try again')
@section('message')<p>For your safety, a page that stays open for a long time stops sending forms.</p><p class="hint">Go back, refresh the page and send it again. If you were signed out, sign in first.</p>@endsection
