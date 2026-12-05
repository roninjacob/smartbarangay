{{-- Prompt 04: switch between the calendar and the list of slots. --}}
<nav class="admin-cal-switch" aria-label="Schedule layout" data-schedule-switch>
    <a href="{{ route('admin.schedules.calendar') }}" @class(['admin-cal-switch-link', 'is-selected' => $current === 'calendar']) @if($current === 'calendar') aria-current="page" @endif>Calendar</a>
    <a href="{{ route('admin.schedules.index') }}" @class(['admin-cal-switch-link', 'is-selected' => $current === 'list']) @if($current === 'list') aria-current="page" @endif>List</a>
</nav>
