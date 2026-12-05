<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GenerateSchedulesRequest;
use App\Http\Requests\Admin\SaveScheduleClosureRequest;
use App\Http\Requests\Admin\SaveScheduleOpenDayRequest;
use App\Models\ScheduleClosure;
use App\Models\ScheduleOpenDay;
use App\Services\ScheduleCalendarChanges;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Closures, open days and slot generation on the Schedules page. The full calendar comes in prompt 04. */
class ScheduleCalendarController extends Controller
{
    public function __construct(private readonly ScheduleCalendarChanges $changes) {}

    public function generate(GenerateSchedulesRequest $request): RedirectResponse
    {
        $counts = $this->changes->generateSlots($request->user(), $request->generationData());
        $skipped = array_filter([
            $counts['closed'] ? $counts['closed'].' on closed dates' : null,
            $counts['existing'] ? $counts['existing'].' already existing' : null,
            $counts['past'] ? $counts['past'].' already started' : null,
        ]);

        return to_route('admin.schedules.index')->with('status', 'Created '.$counts['created'].' '.($counts['created'] === 1 ? 'slot' : 'slots').'.'
            .($skipped ? ' Skipped: '.implode(', ', $skipped).'.' : ''));
    }

    public function storeClosure(SaveScheduleClosureRequest $request): RedirectResponse
    {
        ['closure' => $closure, 'bookings' => $bookings] = $this->changes->addClosure($request->user(), $request->closureData());

        return to_route('admin.schedules.index')->with('status', 'Closure saved: '.$closure->label().'.'
            .($bookings > 0 ? ' '.$bookings.' active '.($bookings === 1 ? 'request is' : 'requests are').' booked on these dates and kept as they are. Review them and contact the residents if needed.' : ''));
    }

    public function destroyClosure(Request $request, ScheduleClosure $closure): RedirectResponse
    {
        $this->changes->removeClosure($request->user(), $closure);

        return to_route('admin.schedules.index')->with('status', 'Closure removed. Its dates are open again unless another closure covers them.');
    }

    public function storeOpenDay(SaveScheduleOpenDayRequest $request): RedirectResponse
    {
        $day = $this->changes->addOpenDay($request->user(), $request->openDayData());

        return to_route('admin.schedules.index')->with('status', 'Open day saved: '.$day->date->format('M j, Y').'. It overrides weekly closures, not closed date ranges.');
    }

    public function destroyOpenDay(Request $request, ScheduleOpenDay $openDay): RedirectResponse
    {
        $this->changes->removeOpenDay($request->user(), $openDay);

        return to_route('admin.schedules.index')->with('status', 'Open day removed.');
    }
}
