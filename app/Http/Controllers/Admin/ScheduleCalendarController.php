<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\OpenScheduleDayRequest;
use App\Http\Requests\Admin\SaveOfficeHoursRequest;
use App\Http\Requests\Admin\SaveSameDayBookingRequest;
use App\Http\Requests\Admin\SaveScheduleClosureRequest;
use App\Http\Requests\Admin\SaveScheduleOpenDayRequest;
use App\Http\Requests\Admin\ShowScheduleCalendarRequest;
use App\Http\Requests\Admin\UpdateDayCapacityRequest;
use App\Models\BarangaySetting;
use App\Models\OfficeHour;
use App\Models\Schedule;
use App\Models\ScheduleClosure;
use App\Models\ScheduleOpenDay;
use App\Services\OfficeHoursSessions;
use App\Services\ScheduleAvailability;
use App\Services\ScheduleCalendar;
use App\Services\ScheduleCalendarChanges;
use App\View\Presenters\OfficeHoursFormPresenter;
use App\View\Presenters\OfficeHoursImpactPresenter;
use App\View\Presenters\SameDayBookingPresenter;
use App\View\Presenters\ScheduleCalendarPresenter;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * The Schedules page: calendar, office hours and closed days, and the day panel's actions. Each change
 * returns to the calendar day (calendar_date) or month (calendar_month) it was sent from.
 */
class ScheduleCalendarController extends Controller
{
    public function __construct(private readonly ScheduleCalendarChanges $changes, private readonly OfficeHoursSessions $sessions) {}

    public function index(ShowScheduleCalendarRequest $request, ScheduleCalendar $calendar, ScheduleAvailability $availability): View
    {
        $today = $availability->today();
        $month = $request->month($today);
        $sameDay = BarangaySetting::sameDayBooking();
        $grid = $calendar->month($month, booking: $sameDay);
        $selected = $request->selectedDate($month, $today);
        $previous = $month->subMonth();
        $next = $month->addMonth();
        $officeHours = $this->sessions->settings();
        $offeredSessions = $this->sessions->offeredSessions($officeHours);

        return view('admin.schedules.calendar', [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => 'Schedules', 'pageHeading' => 'Schedules', 'pageSection' => 'Schedules',
            'month' => $month, 'weeks' => $grid['weeks'], 'monthDays' => $grid['days'],
            'previousMonth' => $calendar->withinRange($previous, $today) ? $previous->format('Y-m') : null,
            'nextMonth' => $calendar->withinRange($next, $today) ? $next->format('Y-m') : null,
            'day' => $selected ? $grid['days'][$selected->toDateString()] : null,
            'daySlots' => $selected ? $calendar->daySlots($selected) : [],
            'officeDay' => $selected !== null && $officeHours['saved'] && $officeHours['days'][$selected->dayOfWeek]['open'],
            'needsAction' => $calendar->needsAction(),
            'calendarReturn' => ['calendar_month' => $month->format('Y-m'), 'calendar_date' => $selected?->toDateString()],
            'officeHours' => $officeHours, 'officeSummary' => $officeHours['saved'] ? $this->sessions->summary($officeHours) : null,
            'officeSessions' => $offeredSessions,
            'officeForm' => new OfficeHoursFormPresenter($officeHours, $request->session()->getOldInput(),
                (bool) $request->session()->get('errors')?->getBag('officeHours')->any()),
            'sameDay' => new SameDayBookingPresenter($sameDay, $offeredSessions,
                $request->session()->getOldInput(), (bool) $request->session()->get('errors')?->getBag('sameDay')->any()),
            'cal' => new ScheduleCalendarPresenter($grid['days']),
            'openChoices' => collect(OfficeHour::SESSIONS)->map(fn (string $name, string $session) => $name.' · '
                .Schedule::formatRange($officeHours['times'][$session][0], $officeHours['times'][$session][1]))->all(),
            'weekdays' => OfficeHour::WEEK, 'sessionNames' => OfficeHour::SESSIONS, 'maxCapacity' => OfficeHour::MAX_CAPACITY,
            'closures' => ScheduleClosure::currentAndUpcoming($today)->get(),
            'openDays' => ScheduleOpenDay::upcoming($today)->get(),
            'today' => $today->toDateString(), 'windowDays' => (int) config('scheduling.max_days_ahead', 60),
        ]);
    }

    public function saveOfficeHours(SaveOfficeHoursRequest $request): RedirectResponse
    {
        $counts = $this->sessions->save($request->user(), $request->officeHoursData());

        return $this->back($request)->with('status', 'Office hours saved. '.$counts['open'].' '.($counts['open'] === 1 ? 'session is' : 'sessions are')
            .' open for the next '.config('scheduling.max_days_ahead', 60).' days.'
            .($counts['turned_off'] > 0 ? ' '.$counts['turned_off'].' booked '.($counts['turned_off'] === 1 ? 'session was' : 'sessions were').' turned off and kept; see Needs action.' : '')
            .($counts['old_times'] > 0 ? ' '.$counts['old_times'].' booked '.($counts['old_times'] === 1 ? 'session keeps its' : 'sessions keep their').' old times.' : '').self::notifiedText($counts['notified']));
    }

    /** The part of the confirm dialog that lists booked days; no content when nothing booked is affected. */
    public function officeHoursImpact(SaveOfficeHoursRequest $request): View|Response
    {
        $impact = new OfficeHoursImpactPresenter($this->sessions->impact($request->officeHoursData()));

        return $impact->isEmpty() ? response()->noContent() : view('admin.schedules.partials.office-hours-impact', ['impact' => $impact]);
    }

    public function saveSameDayBooking(SaveSameDayBookingRequest $request): RedirectResponse
    {
        $booking = $request->booking();
        $this->changes->updateSameDayBooking($request->user(), $booking);

        return $this->back($request)->withFragment('same-day-booking')->with('status', 'Saved. Booking for today closes '.lcfirst($booking->description()).'.');
    }

    public function updateDayCapacity(UpdateDayCapacityRequest $request, string $date): RedirectResponse
    {
        $changed = $this->changes->updateDayCapacity($request->user(), $request->day(), $request->capacities());

        return $this->toDay($request->day())->with('status', $changed > 0 ? 'Capacity saved for this day.' : 'No capacity was changed.');
    }

    public function openDay(OpenScheduleDayRequest $request, string $date): RedirectResponse
    {
        $created = $this->changes->openDaySessions($request->user(), $request->day(), $request->sessions());

        return $this->toDay($request->day())->with('status', 'This day is open: '.$created.' '.($created === 1 ? 'session' : 'sessions').' added.');
    }

    public function storeClosure(SaveScheduleClosureRequest $request): RedirectResponse
    {
        ['closure' => $closure, 'bookings' => $bookings, 'notified' => $notified] = $this->changes->addClosure($request->user(), $request->closureData());

        return $this->back($request)->with('status', 'Closure saved: '.$closure->label().'.'
            .($bookings > 0 ? ' '.$bookings.' active '.($bookings === 1 ? 'request is' : 'requests are').' booked on these dates and kept as they are. Review them and contact the residents if needed.' : '').self::notifiedText($notified));
    }

    public function destroyClosure(Request $request, ScheduleClosure $closure): RedirectResponse
    {
        $this->changes->removeClosure($request->user(), $closure);
        $this->sessions->fill($request->user());

        return $this->back($request)->with('status', 'Closure removed. Its dates are open again unless another closure covers them.');
    }

    public function storeOpenDay(SaveScheduleOpenDayRequest $request): RedirectResponse
    {
        $day = $this->changes->addOpenDay($request->user(), $request->openDayData());
        $created = $this->sessions->fill($request->user())['created'];

        return $this->back($request)->with('status', 'Open day saved: '.$day->date->format('M j, Y').'. '
            .($created > 0 ? $created.' '.($created === 1 ? 'session was' : 'sessions were').' added from your office hours.' : 'Choose its sessions in the day panel.'));
    }

    public function destroyOpenDay(Request $request, ScheduleOpenDay $openDay): RedirectResponse
    {
        $this->changes->removeOpenDay($request->user(), $openDay);

        return $this->back($request)->with('status', 'Open day removed.');
    }

    private static function notifiedText(int $notified): string
    {
        return $notified > 0 ? ' '.$notified.' '.($notified === 1 ? 'resident was' : 'residents were').' notified.' : '';
    }

    private function toDay(CarbonImmutable $date): RedirectResponse
    {
        return redirect()->to(route('admin.schedules.calendar', ['month' => $date->format('Y-m'), 'date' => $date->toDateString()]).'#day-panel');
    }

    private function back(Request $request): RedirectResponse
    {
        $date = $request->input('calendar_date');
        if (is_string($date) && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts) && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return $this->toDay(CarbonImmutable::createFromFormat('!Y-m-d', $date, 'Asia/Manila'));
        }
        $month = $request->input('calendar_month');

        return to_route('admin.schedules.calendar', is_string($month) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) ? ['month' => $month] : []);
    }
}
