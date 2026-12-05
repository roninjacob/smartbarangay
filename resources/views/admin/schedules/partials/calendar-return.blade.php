{{-- On the calendar page, tool forms return to the shown month and day. --}}
@isset($calendarReturn)
    @foreach($calendarReturn as $name => $value)
        @if($value !== null)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
    @endforeach
@endisset
