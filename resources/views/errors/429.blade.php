@extends('errors::shell')
@section('title', 'Too many attempts')
@section('code', '429')
@section('icon')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 2h12"/><path d="M6 22h12"/><path d="M7 2v4l5 6-5 6v4"/><path d="M17 2v4l-5 6 5 6v4"/></svg>@endsection
@section('heading', 'Too many attempts — wait a moment')
@section('message')
    <p>You tried this several times in a short time, so it is paused for your safety.</p>
    <p class="hint">@if($retryAfter)Try again in about {{ $retryAfter >= 90 ? ceil($retryAfter / 60).' minutes' : ($retryAfter === 1 ? '1 second' : $retryAfter.' seconds') }}.@else Wait a minute, then try again.@endif</p>
@endsection
