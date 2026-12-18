{{-- Print today page ni admin. --}}
@extends('layouts.authenticated')
@section('dashboard')
{{--
    "Print today" ($page: PrintQueuePresenter): certificates na ipi-print ngayon, na-print na naghihintay ng
    resident, at ang iba sa likod ng isang button. Puwedeng i-print ni admin ang kahit anong row na hindi
    naka-lock.
--}}
<x-ui.page-hero heading-id="print-queue-heading" eyebrow="Daily work" icon="print" :title="$page->heading()" art="print" :pill="$page->dayLabel()"
    text="For residents who said they will come, so their document is ready when they arrive.">
    @if($page->printCount() > 0)
        <x-slot:actions>
            <form method="POST" action="{{ route('admin.print-queue.print') }}">
                @csrf
                <input type="hidden" name="date" value="{{ $page->date() }}">
                <button class="btn btn-primary btn-lg" type="submit" data-saving-label="Preparing…" data-print-all><x-app-icon name="print"/>{{ $page->printLabel() }}</button>
            </form>
        </x-slot:actions>
    @endif
</x-ui.page-hero>

@if($errors->any())<div class="alert alert-danger" role="alert">@foreach($errors->all() as $error)<p class="mb-0">{{ $error }}</p>@endforeach</div>@endif

<div class="pq-bar" data-reveal>
    <nav class="rv-chips" aria-label="Choose a day">
        @foreach($page->shortcuts() as $day)<a class="rv-chip" href="{{ $day['url'] }}" @if($day['current']) aria-current="page" @endif>{{ $day['label'] }}</a>@endforeach
    </nav>
    <form method="GET" action="{{ route('admin.print-queue.index') }}" class="pq-date">
        <label class="form-label" for="print-date">Another day</label>
        <input class="form-control" id="print-date" name="date" type="date" value="{{ $page->date() }}" required>
        <button class="btn btn-secondary" type="submit">Show</button>
    </form>
</div>

<x-ui.card icon="print" title="Print now" heading-id="print-now-heading" subtitle="Confirmed, or booked less than 24 hours before." data-reveal data-print-main>
    @if($page->main() === [])
        <x-ui.empty-state :title="$page->printed() === [] ? 'No one has confirmed yet.' : 'Everything is printed.'" illustration="documents"><p>{{ $page->printed() === [] ? 'Confirmed residents will show up here.' : 'New confirmations will show up here.' }}</p></x-ui.empty-state>
    @else
        <ul class="pq-list">@foreach($page->main() as $row)@include('admin.print-queue.row', ['primary' => true])@endforeach</ul>
    @endif
</x-ui.card>

@if($page->printed() !== [])
    <x-ui.card icon="check-circle" title="Printed — waiting for the resident" heading-id="printed-heading" data-reveal data-print-printed>
        <ul class="pq-list">@foreach($page->printed() as $row)@include('admin.print-queue.row', ['primary' => false])@endforeach</ul>
        @if($page->readyIds() !== [])
            <form class="pq-ready" method="POST" action="{{ route('admin.print-queue.ready') }}" data-mark-ready>
                @csrf
                <input type="hidden" name="date" value="{{ $page->date() }}">
                @foreach($page->readyIds() as $id)<input type="hidden" name="ids[]" value="{{ $id }}">@endforeach
                <div class="form-check"><input class="form-check-input" id="confirm-signed" type="checkbox" name="confirm_signed" value="1" required><label class="form-check-label" for="confirm-signed">Printed and signed</label></div>
                <button class="btn btn-primary" type="submit" data-saving-label="Saving…"><x-app-icon name="bag"/>Mark all Ready ({{ count($page->readyIds()) }})</button>
            </form>
        @endif
    </x-ui.card>
@endif

@if($page->others() !== [])
    <details class="ui-card pq-others" data-print-others data-reveal>
        <summary><span class="ui-card-icon" aria-hidden="true"><x-app-icon name="clock"/></span><b>{{ $page->othersLabel() }}</b><span class="pq-others-show"><span class="pq-when-closed">Show</span><span class="pq-when-open">Hide</span><x-app-icon name="chevron"/></span></summary>
        <ul class="pq-list">@foreach($page->others() as $row)@include('admin.print-queue.row', ['primary' => false])@endforeach</ul>
    </details>
@endif
@endsection
