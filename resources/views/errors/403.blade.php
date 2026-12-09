@extends('errors::shell')
@section('title', 'No access')
@section('code', '403')
@section('icon')<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>@endsection
@if($residencyMessage)
    @section('heading', 'Residency approval needed')
    @section('message')<p>{{ $residencyMessage }}</p>@endsection
    @section('primary')<a class="btn btn-primary" href="{{ route('resident.profile.edit') }}">Review residency status</a>@endsection
@else
    @section('heading', 'You can’t open this page')
    @section('message')<p>This area is restricted. Your account does not have access to this page.</p><p class="hint">If you think this is a mistake, ask the barangay office.</p>@endsection
@endif
