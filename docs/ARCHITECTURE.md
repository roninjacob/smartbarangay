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

Reusable UI pieces are Blade components in `resources/views/components`; the shared design-system
components are in `components/ui/` (see "UI foundation").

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

## UI foundation (06A-2)

Direction D "Warm Civic" (see `docs/design/`), set in Plus Jakarta Sans, with the "Bahay Check" logo.
Dark mode is `html[data-bs-theme="dark"]` (account preference, or `localStorage` for guests).

### Tokens (`resources/css/tokens.css`)

Every colour, radius, shadow, space, type size and motion value is a `--ds-*` custom property with a light
value in `:root` and a dark value in `:root[data-bs-theme="dark"]`. Groups: surfaces and text, primary /
accent / danger, sidebar (`--ds-side-*`), request status (`--ds-st-{pending,under-review,approved,ready,
completed,rejected,cancelled}-{fg,bg}`), availability (`--ds-av-{available,few,full,closed}-{fg,bg}`),
charts (`--ds-c1`…`--ds-c7`), logo (`--ds-logo-*`), radius (`xs` 10, `sm` 14, default 16, `lg` 22, `xl` 28,
`pill`), shadows, spacing (`--ds-space-1`…`9`), type (`--ds-fs-*`) and motion (`--ds-ease`, `--ds-ease-reveal`,
`--ds-dur-*`, `--ds-stagger` 60ms, `--ds-lift` 3px, `--ds-rise` 14px). `tests/Js/design-tokens.test.js` checks
that every text pair passes AA (4.5:1) and every chart colour reaches 3:1 in both themes.

Older names (`--ds-blue`, `--ds-gold`, `--ds-tint-green`, `--civic-blue`, `--surface`, `--border-color`, …)
remain as aliases at the end of `:root` so page stylesheets that are not redesigned yet keep working. New
code uses the canonical names; aliases are removed as each page is redesigned.

### CSS structure (`resources/css/app.css`)

1. vendor, `tokens.css`, `base.css` (page background, type, links, focus ring, skip link, form basics) and
   `utilities.css`;
2. the existing page stylesheets (services, reservations, reports, calendars, dashboards, …), kept until each
   page is redesigned;
3. `layout.css` (shell), `components.css` (ui components, buttons, theme toggle, toasts) and `motion.css`,
   last so they win ties. Component rules use `:where()` so a page stylesheet can still adjust a component in
   context.

### Shell (`layouts/authenticated.blade.php`, `layout.css`)

- Sidebar from `config/navigation.php`, rendered by `x-app-navigation`. Admin groups: Daily work (Dashboard,
  Requests, Schedules, Residents), Settings (Services & documents, Sitios, Office hours), Insights (Reports
  submenu, Activity log), System (QR Verification, IoT Dashboard), Preferences, Account. Resident groups are
  unchanged. Item keys: `route`, `active` (pattern, or `false` for a link that is never current), `fragment`
  (a page section, for example `#office-hours`) and `children` (a `<details>` submenu, open while one of its
  routes is current). The current link has `aria-current="page"`. Badges come from `AttentionComposer`.
- Widths: full sidebar at 1200px and wider, an icon rail from 992px to 1199px, an off-canvas drawer below
  992px. The topbar button switches rail/full and stores the choice in `localStorage` (`sb-sidebar`); the rule
  is `sidebarIsRail()` in `resources/js/shell-helpers.js` and is repeated inline in `layouts/app.blade.php`
  so the first paint is correct.
- Topbar: page title (and breadcrumbs), theme toggle, notification bell, avatar (account overview).
- Residents also get the bottom bar on phones and tablets (Home, Requests, QR tickets, Account).

### Components (`resources/views/components/ui/`)

| Component | Props | Notes |
| --- | --- | --- |
| `x-ui.button` | `variant` (primary, secondary, ghost, danger), `size` (sm, lg), `href`, `icon`, `iconOnly`, `loading`, `type` | link or button; loading disables it and sets `aria-busy` |
| `x-ui.card` | `title`, `subtitle`, `headingLevel`, `padded`; slot `actions` | radius 22, soft shadow |
| `x-ui.section` | `title`, `id`, `subtitle`, `headingLevel`; slot `actions` | labelled by its heading |
| `x-ui.page-header` | `subtitle`; slot `actions` | the H1 stays in the topbar |
| `x-ui.stat` | `label`, `value`, `icon`, `note`, `tone`, `formatted` | whole numbers count up in the dashboard intro |
| `x-ui.status-badge` | `status` (`ReservationStatus`) | enum label + icon + colour |
| `x-ui.availability-badge` | `status` (`AvailabilityStatus`), `label` | label + icon + colour |
| `x-ui.empty-state` | `title` (attribute or slot), `icon`, `illustration`, `headingLevel` | text and actions in the slot |
| `x-ui.notice` | `severity` (urgent, action, info, success), `icon`, `title`, `count`, `reason`, `href`, `action`, `headingLevel` | attention rows and alerts |
| `x-ui.toast` | `message`, `routine` | flash after a redirect; routine messages become a dismissible toast (`civic-interactions.js`); live notification toasts share the look |
| `x-ui.table` | `label`, `caption` | keyboard-scrollable labelled region |
| `x-ui.field` | `name`, `label`, `type`, `id`, `value`, `help`, `required` | label, help and server error wired with `aria-describedby` (the sign-in pages keep `x-form-field`) |
| `x-ui.option-card` | `name`, `value`, `id`, `checked`, `disabled`, `required`, `describedby` | native radio as a card |
| `x-ui.action-bar` | slot | Back left, primary right; sticky on phones |
| `x-ui.illustration` | `name` (greeting, inbox, calendar, documents) | decorative, drawn from tokens |

Components never query: they receive enums, models or prepared values.

### Motion (`motion.css`, `app-shell.js`, `motion.js`)

Reveal with stagger (`data-reveal`, `data-reveal-group`), hover lift (`.u-lift`), press, theme cross-fade
(`html.is-theme-switching`, added by `theme-toggle.js` for one switch), toast slide-in, skeleton shimmer
(`.u-skeleton`) and count-up (`countUp()` in `motion.js`). Transform and opacity only. With
`prefers-reduced-motion: reduce` every animation and transition is cut to 1ms and hover transforms are off.

### Adding or redesigning a page

1. Extend `layouts.authenticated`; pass `pageHeading`, `roleLabel` and `navigation` as the other controllers do.
2. Build the page from `x-ui.*` components and tokens; add page-only styles to a page stylesheet imported in
   section 2 of `app.css`, using canonical `--ds-*` names only.
3. If the page needs a sidebar entry, add it to `config/navigation.php` (existing routes only).
4. Check 1440, 1024, 768, 390 and 320px in light and dark.

## IoT module (separate and frozen)

The ESP32-CAM scanner API (`/api/iot`), its controllers, services, models,
middleware, config, views, JavaScript, firmware and tests, together with
`QrTicketVerifier` and the admin QR verification page, form a separate module.
It is frozen and excluded from the structure rules above; change it only when a
prompt explicitly says so.
