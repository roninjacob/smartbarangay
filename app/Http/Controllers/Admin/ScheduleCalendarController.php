<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateSchedulesRequest;
use App\Http\Requests\Admin\SaveScheduleClosureRequest;
use App\Http\Requests\Admin\SaveScheduleOpenDayRequest;
use App\Http\Requests\Admin\ShowScheduleCalendarRequest;
use App\Models\ScheduleClosure;
use App\Models\ScheduleOpenDay;
use App\Services\ScheduleAvailability;
use App\Services\ScheduleCalendar;
use App\Services\ScheduleCalendarChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The admin calendar page, plus closures, open days and slot generation. Each change returns to the calendar
 * day (calendar_date) or month (calendar_month) it was sent from, otherwise to the schedules list.
 */
class ScheduleCalendarController extends Controller
{
    public function __construct(private readonly ScheduleCalendarChanges $changes) {}

    public function index(ShowScheduleCalendarRequest $request, ScheduleCalendar $calendar, ScheduleAvailability $availability): View
    {
        $today = $availability->today();
        $month = $request->month($today);
        $grid = $calendar->month($month);
        $selected = $request->selectedDate($month, $today);
        $previous = $month->subMonth();
        $next = $month->addMonth();

        return view('admin.schedules.calendar', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Schedules calendar', 'pageHeading' => 'Schedules & Slots', 'pageSection' => 'Schedules & Slots',
            'month' => $month, 'weeks' => $grid['weeks'], 'monthDays' => $grid['days'],
            'previousMonth' => $calendar->withinRange($previous, $today) ? $previous->format('Y-m') : null,
            'nextMonth' => $calendar->withinRange($next, $today) ? $next->format('Y-m') : null,
            'day' => $selected ? $grid['days'][$selected->toDateString()] : null,
            'daySlots' => $selected ? $calendar->daySlots($selected) : [],
            'needsAction' => $calendar->needsAction(),
            'toolsOpen' => $request->query('tools') === 'open',
            'calendarReturn' => ['calendar_month' => $month->format('Y-m'), 'calendar_date' => $selected?->toDateString()],
            'closures' => ScheduleClosure::currentAndUpcoming($today)->get(),
            'openDays' => ScheduleOpenDay::upcoming($today)->get(),
            'weekdays' => ScheduleClosure::WEEKDAYS, 'slotLengths' => GenerateSchedulesRequest::SLOT_MINUTES,
            'today' => $today->toDateString(), 'maxGenerateDays' => GenerateSchedulesRequest::MAX_DAYS,
        ]);
    }

    public function generate(GenerateSchedulesRequest $request): RedirectResponse
    {
        $counts = $this->changes->generateSlots($request->user(), $request->generationData());
        $skipped = array_filter([
            $counts['closed'] ? $counts['closed'].' on closed dates' : null,
            $counts['existing'] ? $counts['existing'].' already existing' : null,
            $counts['past'] ? $counts['past'].' already started' : null,
        ]);

        return $this->back($request)->with('status', 'Created '.$counts['created'].' '.($counts['created'] === 1 ? 'slot' : 'slots').'.'
            .($skipped ? ' Skipped: '.implode(', ', $skipped).'.' : ''));
    }

    public function storeClosure(SaveScheduleClosureRequest $request): RedirectResponse
    {
        ['closure' => $closure, 'bookings' => $bookings] = $this->changes->addClosure($request->user(), $request->closureData());

        return $this->back($request)->with('status', 'Closure saved: '.$closure->label().'.'
            .($bookings > 0 ? ' '.$bookings.' active '.($bookings === 1 ? 'request is' : 'requests are').' booked on these dates and kept as they are. Review them and contact the residents if needed.' : ''));
    }

    public function destroyClosure(Request $request, ScheduleClosure $closure): RedirectResponse
    {
        $this->changes->removeClosure($request->user(), $closure);

        return $this->back($request)->with('status', 'Closure removed. Its dates are open again unless another closure covers them.');
    }

    public function storeOpenDay(SaveScheduleOpenDayRequest $request): RedirectResponse
    {
        $day = $this->changes->addOpenDay($request->user(), $request->openDayData());

        return $this->back($request)->with('status', 'Open day saved: '.$day->date->format('M j, Y').'. It overrides weekly closures, not closed date ranges.');
    }

    public function destroyOpenDay(Request $request, ScheduleOpenDay $openDay): RedirectResponse
    {
        $this->changes->removeOpenDay($request->user(), $openDay);

        return $this->back($request)->with('status', 'Open day removed.');
    }

    private function back(Request $request): RedirectResponse
    {
        $date = $request->input('calendar_date');
        if (is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return redirect()->to(route('admin.schedules.calendar', ['month' => substr($date, 0, 7), 'date' => $date]).'#day-panel');
        }
        $month = $request->input('calendar_month');
        if (is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            return to_route('admin.schedules.calendar', ['month' => $month]);
        }

        return to_route('admin.schedules.index');
    }
}
