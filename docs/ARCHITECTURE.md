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
- `App\Services\ScheduleCalendarChanges` saves closures and open days and the day panel's capacity and
  "Open this day" changes. Every change is one transaction with ConfigurationAudit. Since 04b the Schedules
  page only makes date closures; weekly closures and open days made earlier still apply and stay listed.
- The booking wizard hides closed and out-of-window slots; `selectSchedule()` and `store()` reject them.
  In `store()` the closure check is a locking read after the slot row lock, and saving a closure first
  locks the bookable slots it covers, so a booking and a closure saved at the same moment are serialized.
- The forms live on the calendar page (`admin/schedules/partials/office-hours` and `closed-days`).

## Office hours and sessions (04b)

- `office_hours` holds one row per open weekday and session (`morning` | `afternoon`; times, capacity
  1–500; unique weekday + session). `App\Models\OfficeHour` has the defaults (Mon–Fri, 08:00–12:00 and
  13:00–17:00, 20 people) shown until the first save. The morning starts before noon and the afternoon at
  noon or later, so a time range names one session.
- `App\Services\OfficeHoursSessions` turns office hours into `schedules` rows with `source = office_hours`,
  from today through the last bookable date. Closed dates, dates that already have a slot with no source
  (made by hand or with "Open this day") and sessions that already started are skipped. `save()` (admin
  card, `SaveOfficeHoursRequest`) also reconciles future sessions: without any request they are updated or
  removed; with requests they keep their times and their capacity never drops below active bookings.
  `fill()` only adds missing sessions, so per-day capacity edits and turned-off sessions survive it.
- `smartbarangay:sync-office-hours` runs `fill()` daily at 00:30 Asia/Manila (`routes/console.php`,
  `withoutOverlapping`); it is idempotent and prints its count. Admin saves write one
  `synced_office_hours_sessions` audit row; the command writes none (audit rows need an admin).
- Labels: `Schedule::timeLabel()` gives "Morning, 8:00 AM – 12:00 PM" when the times match a session,
  otherwise the time range (`OfficeHour::sessionNameFor()`, one query per request). Residents see it in the
  wizard, confirm step, request pages, QR tickets, reminders and the dashboard (`appointment_time_range`).

## Admin calendar

- `GET admin/schedules/calendar` (`ScheduleCalendarController@index`) is the default Schedules page; the
  list (`admin.schedules.index`, "All sessions") is one click away. `ShowScheduleCalendarRequest` reads
  `month=YYYY-MM` (a wrong value or one more than 24 months away falls back to the current month) and
  `date=YYYY-MM-DD` (ignored outside the month; defaults to today in the current month).
- `App\Services\ScheduleCalendar` holds the admin-only data: `month()` (Monday-first weeks, per day: active
  slots, places, booked, status from `ScheduleAvailability::dayStatus()`, the closure from
  `closingClosures()`, "need action" count; 3 queries), `daySlots()` (each slot's requests split into booked
  = occupying and other; 4 queries), and `needsAction()` / `needsActionCount()` (active requests from today
  on whose date is closed or whose slot is inactive; scopes `Reservation::needingScheduleAction`,
  `Schedule::withActiveBookings`, `Schedule::onDates`). Resident names never enter `ScheduleAvailability`.
- The day panel: close the day (`closures.store`, error bag `closeDay`), reopen a single-day closure
  (`closures.destroy`), open a weekly-closed day (`open-days.store`), change capacity for the day
  (`PATCH schedules/days/{date}/capacity`, bag `dayCapacity`, never below active bookings), open a
  non-office day with Morning and/or Afternoon (`POST schedules/days/{date}/sessions`, bag `openSessions`,
  source null), and turn a session on or off (`schedules.status`; `return_filters[calendar]` brings the
  admin back). "All sessions (advanced)" links to the list. Multi-day ranges are shown, not split. Bookings are never edited or cancelled here.
- `AdminAttention` item `schedule_action` counts the same "needs action" requests and links to the calendar.
- Below 576px the grid becomes an agenda list (`resources/css/admin-calendar.css`). No JavaScript.

## Resident calendar picker

- Wizard step 3 (`GET resident/reservations/schedule`, `ReservationController@schedule`). `ShowScheduleStepRequest`
  reads `month=YYYY-MM` and `date=YYYY-MM-DD`; wrong values are ignored, never an error page.
- `App\Services\ResidentSchedulePicker` arranges what `ScheduleAvailability::month()` returns: the month is
  the first valid candidate (query, the draft slot's month, the month a stale choice was sent back to) inside
  the current Philippine month through the month of `lastBookableDate()`, else the current month. It builds
  Monday-first weeks, day cells (status text, closed reason, aria text, today, selected), the open-day list for
  phones, the session cards of the selected date (`OfficeHour::sessionNameFor()`, `Schedule::formatRange()` /
  `labelFor()`, places left) and the empty-month note (one extra query, only when the month has no open day).
  Its output never holds names, request ids or capacities.
- Selection: the `date` query inside the month, else the draft slot's date, else the first open date.
  Only Available and Few left days are links (`?month=…&date=…#sessions`); cards submit to the existing
  `selectSchedule`, and every booking check and message is unchanged. When a choice turns stale, `restartAt()`
  stores `reservation_wizard.calendar_month`, so the calendar reopens on that month.
- Styles in `resources/css/resident-calendar.css` (tokens only; the grid becomes a list of open days below
  576px). No JavaScript. The page uses a fixed number of queries whatever the number of slots or bookings.

## IoT module (separate and frozen)

The ESP32-CAM scanner API (`/api/iot`), its controllers, services, models,
middleware, config, views, JavaScript, firmware and tests, together with
`QrTicketVerifier` and the admin QR verification page, form a separate module.
It is frozen and excluded from the structure rules above; change it only when a
prompt explicitly says so.
