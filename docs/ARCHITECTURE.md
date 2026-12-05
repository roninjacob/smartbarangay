# SmartBarangay architecture (for code reviewers)

SmartBarangay is a Laravel 12 application that follows the standard
Model–View–Controller structure. This page explains where each kind of code
lives, with real examples from the repository.

## Request flow

```
Route (routes/web.php)
  → Middleware (access: signed in, active, verified, role, residency)
  → Form Request (validation)
  → Controller (thin: calls models / services)
  → Model (data and queries) and, when needed, a Service (multi-model rule)
  → View (Blade) → HTML
```

## Models — data and queries (`app/Models`)

Models hold relationships, query scopes, accessors and small data methods.
Filters, sorting, aggregates and joins live here, behind named scopes.

- `Reservation::scopeFollowup()` chooses the admin follow-up lists
  ("Past appointment, not reviewed", missed appointments, cancellation
  requests). Its date rule is `scopePastNotReviewed()` /
  `scopePastAppointmentWithoutArrival()`.
- `Reservation::arrival()` is the recorded check-in as a relationship, and the
  accessors `appointment_starts_at`, `appointment_ends_at` and
  `appointment_time_range` turn the preserved appointment snapshot into
  Philippine-time values and the "9:00 AM – 10:00 AM" label used by the views.
- `User::scopeResidents()`, `scopeSearch()`, `scopeInSitio()` and
  `scopeWithSitioName()` build the admin residents list.

## Controllers — request → model/service → view (`app/Http/Controllers`)

Controllers are thin: they receive a validated request, chain named model
scopes or call a service, and return a view or a redirect.

```php
// Admin\UserController::index
$users = User::residents()->select([...])
    ->search($search)->accountStatus($filters['status'] ?? null)
    ->verification($filters['verification'] ?? null)->residency($filters['residency'] ?? null)
    ->inSitio($filters['sitio'] ?? null)->withSitioName()
    ->newestFirst()->paginate(10)->appends($filters);
```

Loading a single record by key, through a relationship for ownership
(`$request->user()->reservations()->whereKey($id)->firstOrFail()`), or locking
it inside the action's own transaction (`Sitio::lockForUpdate()->findOrFail()`)
is fine in a controller. Filters and list queries are not.

## Form Requests — validation (`app/Http/Requests`)

Every input with more than two rules is validated by a Form Request, for
example `Admin\FilterSchedulesRequest`, `Admin\OfficeCancelRequest` and
`Auth\RegisterRequest`. Validation always runs on the server, even when the
browser also checks the form.

## Services — rules that span several models (`app/Services`)

A service is used when one action changes several models in a single database
transaction with row locks. Services call model scopes instead of writing raw
queries.

- `ReservationFollowups::markMissed()` locks the reservation, records the
  missed-appointment review, cancels the request, writes the status history and
  sends the notification — all in one transaction.
- `ReservationPayments`, `GeneratedReservationDocuments`, `ReservationNotifications`
  and `AccountNotifications` follow the same pattern.
- The reporting services (`ReportQueries`, `ReservationReports`, …) are query
  objects for the report pages and CSV exports.

## Views and components — UI only (`resources/views`)

Blade views only display data. They contain no queries, no `app(...)` calls and
no business rules. Data comes from:

- the controller (for example `paymentBlockReason` and `editRevision`);
- a view composer for partials shared by several pages
  (`app/View/Composers/ReservationFollowupsComposer` for the follow-up panel,
  `ResidentAccountComposer` for the residency banner, the sitio note and the
  address fields; registered in `AppServiceProvider`);
- model accessors (for example `$reservation->appointment_time_range`).

Reusable UI pieces are Blade components in `resources/views/components`.

## Middleware — access (`app/Http/Middleware`)

Role, active account, residency approval and IoT device authentication are
enforced by middleware on the routes, plus ownership checks in queries.

## Operations: reporting manifest and address recompute

The admin reports work without any extra setup. An optional reviewed
exclusions manifest (`REPORTING_MANIFEST_PATH`, default
`storage/app/private/reporting/exclusions.json`) can list test reservations to
leave out of every report; when the file does not exist, all recorded requests
are included and each report page says so. A manifest that exists but is
unreadable, invalid, unreviewed or bound to another database still blocks the
reports. `php artisan smartbarangay:reporting-check` prints
"Configuration: no manifest (all records included)" in that case.
`php artisan smartbarangay:recompute-addresses` recomputes the recorded address
of residents who chose a sitio (for example after the duplicate-street rule).
It is a dry run that prints counts only; add `--execute` to save. It changes
only `users.address`, never residency, request snapshots or certificates.

## Operations: attention center and scheduled notifications

`App\Services\AdminAttention` is the one source for the admin "Needs your
attention" panel, the login popup, the nav badges and the daily summary. Every
count comes from a model scope; counts are computed once per request.
Two scheduled commands (in `routes/console.php`, Asia/Manila time,
`withoutOverlapping`) create in-app notifications only, never email, and never
change status, payment, check-in or QR use:

- `smartbarangay:admin-daily-summary` at 07:00: one "Daily Summary" per admin
  per day, only when something needs action.
- `smartbarangay:resident-reminders` at 18:00: "Appointment Tomorrow" and
  "Document Waiting for Pickup" reminders, at most once per request.

Both rely on the existing `schedule:run` cron (every minute); no new cron
entry is needed. Event keys make a repeated run safe.

## Calendar: closures, open days, slot generation and availability

- `schedule_closures` close a date range (`dates`, at most 366 days) or weekdays (`weekly`, with or
  without an end date). `schedule_open_days` reopen one date that a weekly closure covers; a date-range
  closure still wins. Closing never cancels or edits requests and never deletes slots;
  `ScheduleAvailability::bookingsOn()` / `bookingsAffectedBy()` list the active requests to review.
- `App\Services\ScheduleAvailability` is the one source for availability (Philippine dates and times):
  closed dates, the booking window (`config/scheduling.php`, `max_days_ahead`, default 60), date and slot
  statuses (`App\Enums\AvailabilityStatus`) and the "Few left" rule (`isFewLeft()`: at most 2 places or
  20% of capacity). Remaining places use `ReservationStatus::occupyingStatuses()`. Resident-facing output
  holds only statuses, remaining counts and times. A month costs three queries.
- `App\Services\ScheduleCalendarChanges` saves closures and open days and generates slots (up to 92 days,
  15/30/60-minute slots, capacity 1–500), skipping closed dates, existing slots and times that already
  started. Every change is one transaction with ConfigurationAudit.
- The booking wizard hides closed and out-of-window slots; `selectSchedule()` and `store()` reject them.
  In `store()` the closure check is a locking read after the slot row lock, and saving a closure first
  locks the bookable slots it covers, so a booking and a closure saved at the same moment are serialized.
- The admin forms are shared by the Schedules list and the admin calendar
  (`admin/schedules/partials/calendar-tools`).

## Admin calendar

- `GET admin/schedules/calendar` (`ScheduleCalendarController@index`) is the default Schedules page; the
  list (`admin.schedules.index`) is one click away ("Calendar | List"). `ShowScheduleCalendarRequest` reads
  `month=YYYY-MM` (a wrong value or one more than 24 months away falls back to the current month) and
  `date=YYYY-MM-DD` (ignored outside the month; defaults to today in the current month).
- `App\Services\ScheduleCalendar` holds the admin-only data: `month()` (Monday-first weeks, per day: active
  slots, places, booked, status from `ScheduleAvailability::dayStatus()`, the closure from
  `closingClosures()`, "need action" count; 3 queries), `daySlots()` (each slot's requests split into booked
  = occupying and other; 4 queries), and `needsAction()` / `needsActionCount()` (active requests from today
  on whose date is closed or whose slot is inactive; scopes `Reservation::needingScheduleAction`,
  `Schedule::withActiveBookings`, `Schedule::onDates`). Resident names never enter `ScheduleAvailability`.
- The day panel reuses the existing routes: close the day (`closures.store`, error bag `closeDay`), reopen a
  single-day closure (`closures.destroy`), open a weekly-closed day (`open-days.store`), add slots for the
  day (`generate`, error bag `daySlots`), and edit / activate / deactivate a slot (`return_filters[calendar]`
  brings the admin back). Multi-day ranges are shown, not split. Bookings are never edited or cancelled here.
- `AdminAttention` item `schedule_action` counts the same "needs action" requests and links to the calendar.
- Below 576px the grid becomes an agenda list (`resources/css/admin-calendar.css`). No JavaScript.

## IoT module (separate and frozen)

The ESP32-CAM scanner API (`/api/iot`), its controllers, services, models,
middleware, config, views, JavaScript, firmware and tests, together with
`QrTicketVerifier` and the admin QR verification page, form a separate module.
It is frozen and excluded from the structure rules above; change it only when a
prompt explicitly says so.
