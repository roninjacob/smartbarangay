<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\FilterSchedulesRequest;
use App\Http\Requests\Admin\SaveScheduleRequest;
use App\Http\Requests\Admin\UpdateScheduleStatusRequest;
use App\Models\Schedule;
use App\Services\AccountEligibility;
use App\Services\ConfigurationAudit;
use App\Services\ScheduleAvailability;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function index(FilterSchedulesRequest $request): View
    {
        $filters = $request->validated();
        $view = $filters['view'] ?? 'upcoming';
        $asOf = now('Asia/Manila');
        $query = Schedule::withExists('reservations')->withCount('occupiedReservations')
            ->timeView($view, $asOf)
            ->activeStatus($filters['status'] ?? null)
            ->betweenDates($filters['from'] ?? null, $filters['to'] ?? null);
        $direction = $view === 'past' ? 'desc' : 'asc';
        $schedules = $query->chronological($direction)->paginate(15)->withQueryString();
        $availability = app(ScheduleAvailability::class);
        $pageDates = $schedules->getCollection()->map(fn (Schedule $schedule) => $schedule->date)->sort()->values();

        return view('admin.schedules.index', [
            ...$this->shellData('All sessions'),
            'view' => $view, 'filters' => $filters, 'asOf' => $asOf,
            'returnContext' => [...$filters, 'view' => $view, 'page' => max(1, $request->integer('page', 1))],
            'schedules' => $schedules,
            'closedDates' => $pageDates->isEmpty() ? [] : $availability->closedDates($pageDates->first(), $pageDates->last()),
        ]);
    }

    public function create(Request $request): View
    {
        $context = $this->returnContext($request);

        return view('admin.schedules.form', [...$this->shellData('Add session'), 'schedule' => new Schedule, 'returnContext' => $context, 'backUrl' => $this->backUrl($context)]);
    }

    public function store(SaveScheduleRequest $request): RedirectResponse
    {
        $context = $this->returnContext($request);
        try {
            DB::transaction(function () use ($request) {
                app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
                $candidate = new Schedule($request->scheduleData());
                if (! $candidate->startsInFuture()) {
                    throw ValidationException::withMessages(['date' => 'Choose a future start time in Philippine time.']);
                }
                $schedule = Schedule::create([...$request->scheduleData(), 'is_active' => true]);
                $audit = app(ConfigurationAudit::class);
                $audit->record($request->user(), $schedule, 'created', [], $audit->values($schedule));
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['date' => 'A schedule with this date and time range already exists.']);
        }

        return redirect()->to($this->backUrl($context))->with('status', 'Schedule created successfully.');
    }

    public function edit(Request $request, Schedule $schedule): View
    {
        $schedule->loadExists('reservations');
        $context = $this->returnContext($request);

        return view('admin.schedules.form', [...$this->shellData('Edit session'), 'schedule' => $schedule, 'returnContext' => $context, 'backUrl' => $this->backUrl($context),
            'editRevision' => app(ConfigurationAudit::class)->revision($schedule)]);
    }

    public function update(SaveScheduleRequest $request, Schedule $schedule): RedirectResponse
    {
        $context = $this->returnContext($request);
        try {
            DB::transaction(function () use ($request, $schedule) {
                app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
                $locked = Schedule::lockForUpdate()->findOrFail($schedule->id);
                $audit = app(ConfigurationAudit::class);
                $audit->requireRevision($locked, $request->input('edit_revision'));
                $old = $audit->values($locked);
                $data = $request->scheduleData();
                $moved = $data['date'] !== $locked->date->toDateString() || ! $locked->hasTimes($data['start_time'], $data['end_time']);
                if ($moved && $locked->reservations()->lockForUpdate()->first(['id'])) {
                    throw ValidationException::withMessages(['date' => 'Date and time cannot be changed after a reservation is linked. Create another schedule instead.']);
                }
                if ($request->integer('capacity') < $locked->lockedOccupancy()) {
                    throw ValidationException::withMessages(['capacity' => 'Capacity cannot be lower than the number of occupying reservations.']);
                }
                if ($moved && ! (new Schedule($data))->startsInFuture()) {
                    throw ValidationException::withMessages(['date' => 'Choose a future start time in Philippine time.']);
                }
                // A session with its own date or time is made by hand now, so a later office hours change leaves it alone.
                $locked->fill($data)->forceFill($moved ? ['source' => null] : [])->save();
                $audit->record($request->user(), $locked, 'updated', $old, $audit->values($locked));
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw ValidationException::withMessages(['date' => 'A schedule with this date and time range already exists.']);
        }

        return redirect()->to($this->backUrl($context))->with('status', 'Schedule updated successfully.');
    }

    public function updateStatus(UpdateScheduleStatusRequest $request, Schedule $schedule): RedirectResponse
    {
        $context = $this->returnContext($request);
        DB::transaction(function () use ($request, $schedule): void {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $locked = Schedule::lockForUpdate()->findOrFail($schedule->id);
            if ($request->boolean('is_active') && ! $locked->startsInFuture()) {
                throw ValidationException::withMessages(['is_active' => 'This session has already started and cannot be turned on. Add a new upcoming session instead.']);
            }
            // Booked residents are counted under the lock, so a booking made while the page was open is seen too.
            if (! $request->boolean('is_active') && $locked->is_active && ($booked = $locked->lockedOccupancy()) > 0) {
                throw ValidationException::withMessages(['is_active' => Schedule::bookedLockMessage($booked)]);
            }
            $audit = app(ConfigurationAudit::class);
            $old = $audit->values($locked);
            $locked->update(['is_active' => $request->boolean('is_active')]);
            $audit->record($request->user(), $locked, 'updated', $old, $audit->values($locked));
        });

        return redirect()->to($this->backUrl($context))->with('status', $request->boolean('is_active')
            ? 'Session turned on.' : 'Session turned off. Residents can no longer choose it.');
    }

    public function destroy(Request $request, Schedule $schedule): RedirectResponse
    {
        $context = $this->returnContext($request);
        $deleted = DB::transaction(function () use ($request, $schedule): bool {
            app(AccountEligibility::class)->lock($request->user(), UserRole::Admin);
            $locked = Schedule::whereKey($schedule->id)->lockForUpdate()->firstOrFail();
            if ($locked->reservations()->exists()) {
                return false;
            }
            $audit = app(ConfigurationAudit::class);
            $old = $audit->values($locked);
            $locked->delete();
            $audit->record($request->user(), $locked, 'deleted', $old, []);

            return true;
        });
        $redirect = redirect()->to($this->backUrl($context));

        return $deleted
            ? $redirect->with('status', 'Unused schedule deleted successfully.')
            : $redirect->withErrors(['schedule' => 'This schedule is linked to an existing reservation and cannot be deleted.']);
    }

    private function returnContext(Request $request): array
    {
        $data = $request->validate([
            'return_filters' => ['sometimes', 'array:view,status,from,to,page,calendar'],
            'return_filters.view' => ['sometimes', 'required', 'in:upcoming,past'],
            'return_filters.status' => ['nullable', 'in:active,inactive'],
            'return_filters.from' => ['nullable', 'date_format:Y-m-d'],
            'return_filters.to' => ['nullable', 'date_format:Y-m-d', ...($request->filled('return_filters.from') ? ['after_or_equal:return_filters.from'] : [])],
            'return_filters.page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
            'return_filters.calendar' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        return $data['return_filters'] ?? [];
    }

    /** Back to the calendar day the admin came from, otherwise to the list with its filters. */
    private function backUrl(array $context): string
    {
        return isset($context['calendar'])
            ? route('admin.schedules.calendar', ['month' => substr($context['calendar'], 0, 7), 'date' => $context['calendar']]).'#day-panel'
            : route('admin.schedules.index', $context);
    }

    private function shellData(string $heading): array
    {
        return [
            'roleLabel' => 'Admin', 'navigation' => config('navigation.admin'), 'dashboardDate' => now('Asia/Manila'),
            'pageTitle' => $heading, 'pageHeading' => $heading, 'pageSection' => 'Schedules',
        ];
    }
}
