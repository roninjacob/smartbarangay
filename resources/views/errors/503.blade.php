@extends('errors::shell')
@section('title', 'Being updated')
@section('code', '503')
@section('icon')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.2L3 17.8V21h3.2l6.3-6.3a4 4 0 0 0 5.2-5.4l-2.6 2.6-2.4-.6-.6-2.4Z"/></svg>@endsection
@section('heading', 'SmartBarangay is being updated — back in a minute')
@section('message')<p>Your requests and records are safe. The page will work again shortly.</p><p class="hint">@if($retryAfter)Try again in about {{ $retryAfter >= 90 ? ceil($retryAfter / 60).' minutes' : $retryAfter.' seconds' }}.@else Please try again in a minute.@endif</p>@endsection
@section('primary')<a class="btn btn-primary" href="{{ url()->current() }}">Try again</a>@endsection
