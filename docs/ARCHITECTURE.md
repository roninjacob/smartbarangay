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
- `ResidencyResubmissions` and `MessageThreads` (08D) follow it too: one locked transaction writes the change, its
  activity row and its notifications.
- The reporting services (`ReportQueries`, `ReservationReports`, …) are query
  objects for the report pages and CSV exports.
- `ServiceSetupStatus` (06C) reads, without changing anything, how far a service is
  set up: fee, requirements, official PDF and document configuration (ready,
  inactive, missing or needs attention). `setup($service, $step)` loads the
  relations once and returns the `ServiceSetupPresenter` for the setup pages.

## Views and components — UI only (`resources/views`)

Blade views only display data. They contain no queries, no `app(...)` calls and
no business rules. Data comes from:

- the controller (for example `paymentBlockReason` and `editRevision`);
- a view composer for partials shared by several pages
  (`app/View/Composers/ReservationFollowupsComposer` for the follow-up panel,
  `ResidentAccountComposer` for the residency banner, the sitio note and the
  address fields; registered in `AppServiceProvider`);
- model accessors (for example `$reservation->appointment_time_range`);
- a presenter for pages with a lot of display logic (see "Presenters" below).

Reusable UI pieces are Blade components in `resources/views/components`; the shared design-system
components are in `components/ui/` (see "UI foundation").

### Presenters (`app/View/Presenters`)

A presenter is a small `final` class that turns data the controller already loaded into labels,
links and states for one page, so the Blade file keeps no `@php` blocks. Presenters run no queries
and change nothing; the controller builds them and passes them to the view.

| Presenter | Page | What it prepares |
| --- | --- | --- |
| `AdminDashboardPresenter` | `dashboards/admin` | greeting, office line, the four stats, collections line, today's appointments grouped by session, quick actions |
| `AdminRequestListPresenter` | `admin/reservations/index` | status chips with counts (keeping the other filters), the status spread bar, the review and pickup links, empty-state title |
| `ResidentListPresenter` | `admin/users/index` | active filter count and removable filter chips (each chip links to the list without that filter), the four totals above the list |
| `ReservationDetailPresenter` | `admin/reservations/show` | header meta, the one main action per status or pickup step, pickup checklist steps, icon and colour of each activity entry, which "More actions" are shown |
| `ScheduleCalendarPresenter` | `admin/schedules/calendar` | day links, status text, places left, fill bar, the four month totals, phone agenda |
| `SameDayBookingPresenter` | `admin/schedules/partials/same-day-booking` | the choices, typed values after a failed save and the closing time per session |
| `ClosedDayImpactPresenter` | `admin/schedules/partials/closed-day-impact` | the words of the confirm dialog before a day with bookings is closed: who is cancelled, who stays and why |
| `OfficeHoursImpactPresenter` | `admin/schedules/partials/office-hours-impact` | the words of the confirm dialog before office hours are saved: new times, booked sessions that stay on |
| `OfficeHoursFormPresenter` | `admin/schedules/partials/office-hours` | form values after a failed save (old input first) |
| `ResidentDetailPresenter` | `admin/users/show` | sitio and contact lines with their fallbacks |
| `ResidentHomePresenter` | `dashboards/resident` | Filipino greeting, newest request progress, next appointment, whether a new request is allowed |
| `ReportChartPresenter` | `admin/reports/*` | chart geometry and a takeaway title from the report services' data (columns, service bars, status donut, collections line), axis titles and the "View data" table rows |

| `ReportPagePresenter` | `admin/reports/*` (shared header, filter bar, KPIs) | report name and explanation, preset links, the Custom range values, the range in words, removable chips, the CSV URL, the printed-on time, three or four KPI cards and the page's charts |
| `PickupPlanPresenter` | `resident/reservations/pickup-plan` | the one question or answer of "Will you come?", its icon and tone, the days to choose |
| `PickupPlanSummary` | admin request page and print list | the office's label: Confirmed, Not confirmed, Can't make it, Will pick up on … |
| `PrintQueuePresenter` | `admin/print-queue/*` | heading, day links, the rows of each list with badge, lock reason and print link |
| `ActivityLogPagePresenter` | `admin/activity-log/index` | All time / date preset links, Custom range values, the range in words, category and admin options, hidden fields that keep the other filters, removable chips, the sign-in problems link, the CSV URL |
| `ActivityEntryPresenter` | `admin/activity-log/index` (one entry) | event label and category, Manila exact and relative time, actor, target link, summary, before/after rows, note, IP and device |
| `SearchResultsPresenter` | search suggestions (JSON) and `admin/search/index` | grouped rows with title, meta, badge and URL; masked contact details |
| `ServiceSetupPresenter` | `admin/services/setup` and its four steps | step list with done/current/todo states and links, Back/Continue links, readiness label, the activation warning text, the review checklist |
| `DocumentDesignerPresenter` | `admin/document-builder/designer` | the designer's JSON (fields with sample values, placements, version, PDF URL, typography) and the field groups for the side panel |
| `ReservationWizardPresenter` | `resident/reservations/wizard` and steps 1–4 | the four steps with done/current/todo states and back links, step label, whether step 1 shows the search, one service card (fee in words, what to bring, why it cannot be chosen), the reviewed fee |
| `ResidentRequestListPresenter` | `resident/reservations/index` (My Requests) | filter chips with counts, the Active and Past sections, one card per request (date, session, progress, next step, submitted date) |
| `ResidentRequestPresenter` | `resident/reservations/show` | the one next action per status, the status timeline rows and their resident messages, progress, payment badge tone, session text |
| `ResidentTicketPresenter` | `resident/qr-tickets/*` | ticket card lines and the ticket state (ready, historical, unavailable) with its wording |
| `NotificationFeedPresenter` | bell menu (`partials/notification-bell`, via the bell composer) and `notifications/index` | one item (title, message, category and icon, relative and exact time, Open label, open/read URLs), Today / Yesterday / Earlier groups, read and category chips with counts from `User::notificationCounts()`, the empty state per filter, the page subtitle per role |
| `ResidencyReviewPresenter` | `admin/users/show` and its residency partials | why the resident waits, the "What changed" rows, the always visible current status, the decisions with their confirm-dialog texts |
| `ResidencyResubmitPresenter` | `profile/residency-resubmit` | wording of "Submit for review" and "Request review again" |
| `MessageThreadPresenter`, `MessageInboxPresenter`, `ResidentMessagesPresenter` | `messages/thread`, `admin/messages/index`, `resident/messages/index` | one conversation as one side sees it (also the JSON rows of the live update); filter chips and rows of the admin list; rows of the resident list |
| `ProfilePresenter` | `profile/edit` | header card (initial, role and residency badges, email, contact, sitio), the Personal / Address / Contact sections with their fields and the other sections' stored values as hidden fields, sitio options, the residency reset note flag, the combined form for legacy residents |
| `ResidentRequestCopy` | shared by the four above | plain resident wording: next step per status, session line ("Morning · 8:00 AM – 12:00 PM"), "Free" for a zero fee, flow progress |

The queries these pages need are model scopes: `Reservation::adminFilters()`, `dayAgenda()`,
`submittedBetween()`, `Schedule::daySessions()` and `User::residentChangeNotices()`.

## Service setup (06C)

Services & documents is one guided flow per service, drawn by `admin/services/setup.blade.php` with
`x-ui.setup-steps` and `x-ui.setup-checklist`:

1. Details & fee — `services.create` / `services.edit`
2. Requirements — `services.requirements.*`
3. Document — `services.document-configuration.*`, the field form and the layout designer
4. Review & publish — `services.certificates.index` (summary, publish, sample preview)

No route was added. "Save and continue" buttons send an optional `next` value (validated with an `in:` list in
`SaveServiceRequest`, `UpdateServiceStatusRequest`, `RemoveServiceTemplateRequest`); without it every redirect
is the same as before. Activating an unfinished service only shows a warning in the confirm dialog; the
existing rules are unchanged.

### Certificate typography and text layout (one source)

- `config/certificate.php` + `App\Support\CertificateTypography`: the typeface (serif by default), line height
  1.2, sizes 4–72 pt, shrink step 0.25 pt, and the bundled font files in `resources/fonts/certificate/`
  (DejaVu Serif/Sans Condensed, Bitstream Vera/DejaVu licence in `LICENSE.txt`).
- `App\Support\CertificateTextLayout` (PHP, used by `FinalCertificatePdf` through tFPDF) and
  `resources/js/certificate-text-layout.js` (designer canvas and the step 4 sample preview) break lines and
  shrink text the same way; both are checked against `tests/Fixtures/certificate-text-layout.json`.
- `resources/js/certificate-canvas.js` draws the text with the same TTF loaded by `@font-face`, kerning off and
  the PDF baseline (`top + size + line × size × 1.2`), so the preview matches the PDF.

### Barangay officials and office fields (06C-2)

- `barangay_settings` (key unique, value ≤ 120) holds `punong_barangay_name` and `barangay_secretary_name` (and `same_day_booking`, see the schedules section);
  `App\Models\BarangaySetting::officialNames()` reads them. Saved from the Settings card through
  `PUT /admin/settings/officials` (`admin.settings.officials.update`, `UpdateBarangayOfficialsRequest`,
  `BarangayOfficialsController`), in one transaction with a `ConfigurationAudit` entry (`barangay_setting`).
- `DocumentField::OFFICE_FIELDS`: `punong_barangay_name`, `barangay_secretary_name`, `prepared_by` are system
  fields like the issue date: they are not taken from the resident profile and are resolved by
  `DocumentSystemFields::office()` when the Admin previews or finalizes (`prepared_by` = the Admin's full name;
  blank in a resident's own preview). Resident submission never requires them.
- `GeneratedReservationDocuments::officialsBlock()` blocks finalize, with a link to Settings, while a name the
  template uses is missing. An existing final certificate is never regenerated, so a later name change does not
  touch it. `ServiceSetupStatus` / `ServiceSetupPresenter` show the same warning on the setup checklist and the
  Review step.

### Certificate font set

The bundled set stays DejaVu Serif Condensed (default) and DejaVu Sans Condensed. Liberation Serif was not
added: no official copy was available offline (only Liberation Sans ships inside `pdfjs-dist`), and the task
forbids unofficial downloads.

## Resident pages (06D)

| Page | Route | View | Data |
| --- | --- | --- | --- |
| Home | `resident.home` | `dashboards/resident` | `ResidentHomePresenter` |
| New request (4 steps) | `resident.reservations.create`, `.requirements`, `.schedule`, `.confirm` (+ their POSTs, `.store`) | `resident/reservations/wizard` + `step-1`…`step-4` | `ReservationWizardPresenter`; draft and tokens in the `reservation_wizard` session as before |
| My Requests | `resident.reservations.index` (`?view=all,active,completed,closed,history`, `?search=`) | `resident/reservations/index` | `Reservation::inResidentView()`, `activeFirst()`, `newestFirst()`, `countsByStatus()`; `ResidentRequestListPresenter` |
| Request details | `resident.reservations.show` (`?page=` pages the timeline) | `resident/reservations/show` | `residentVisibleHistories()`; `ResidentRequestPresenter` |
| QR tickets | `resident.qr-tickets.index`, `.show` | `resident/qr-tickets/index`, `show` | `QrTicket::ownedBy()`; `ResidentTicketPresenter` |

- The bottom bar (phones and tablets) has Home, My Requests, QR tickets and Account; the sidebar shows the same
  pages plus New request and Notifications. Page titles are the navigation labels.
- My Requests replaces the separate My Reservations and Request Status pages. The old URLs stay as redirects:
  `GET resident/request-status` → My Requests, `GET resident/request-status/{reservation}` → the request details
  (the `page` query is kept). The details redirect loads the reservation through the resident's own
  `reservations()` first, so a foreign or missing id is still a 404 and no history is read.
- The details page merges the old details (appointment, requirements, files, answers, payment, follow-ups) with
  the old status timeline. Timeline messages keep the resident wording: "Message from the office:" for a
  rejection or an office cancellation, "Note from the office:" for the other office notes (missed appointment,
  a decided cancellation request), and "Your cancellation reason:". `residentVisibleHistories()` exposes only an
  `office_cancelled` flag, never the notes.
- Cancelling a Pending request is the same POST (`resident.reservations.cancel`, `reason` required, max 2000)
  through the shared confirm dialog (`data-confirm`), not a modal; it returns to the request details.
- Uploads stay on the review step, where they are submitted with the request; step 2 lists what to prepare.

### Notifications and account pages (06E)

- **Bell menu** (`partials/notification-bell`): Bootstrap dropdown (Escape, outside click and arrow keys), the five
  newest notifications as POST forms to `{role}.notifications.open`, "Mark all as read" while anything is unread.
  `notification-live.js` polls the summary endpoint (30 s, doubling to 5 min after errors, only while visible),
  updates the badge and the "N unread" label, and shows new items as toasts one at a time, never more than three
  stacked (`toastPlan()` and `toastsToClose()` in `notification-live-helpers.js`); a burst shows a summary toast.
- **Notifications page** (`notifications/index`, `notifications/item`): chips keep the other filter, groups by
  Manila day, 15 per page. Counts come from one grouped query (`User::notificationCounts()`).
- **Attention popup** (`partials/admin-attention-popup`): built by `AttentionComposer::popup` once after sign-in,
  never on `admin.qr-verification.*`, `admin.iot-dashboard.*` or `admin.iot-scanner.*`; "Remind me later" only
  closes it, the dashboard panel keeps the same items.
- **Profile sections**: every section form PUTs to `{role}.profile.update` (unchanged `UpdateProfileRequest`).
  The fields of the other sections are posted as hidden stored values, so one section saves alone and an
  unchanged value never resets residency (`ResidencyProfileChanges` compares dirty attributes). Residents
  without a structured name keep one combined form (`partials/resident-identity-fields`, shared with registration).
  Demographics keep their own route. Photo upload previews in the browser (`profile.js`); removal goes through the
  shared confirm dialog.
- **Settings**: Appearance (light/dark, previewed live by `user-preferences.js`, saved per account), About, and for
  Admin the Barangay officials card and System controls.

### Reports and Activity log (06F)

- **One layout** for `admin/reports/{reservations,collections,checkins,documents}`: `partials/header` (name,
  explanation, range pill, Print and Download CSV, and the print-only header), `partials/filter-bar` (presets,
  Custom, errors, the range in words with the scope note, removable chips) and `partials/kpis`. Check-ins and
  Finalized PDFs share `partials/recorded-events`. Each controller builds a `ReportPagePresenter` from the
  validated filters, the resolved period and the service data and passes `page` plus `overTime`, `byService`
  and `byStatus` (null when there is nothing to draw, so the view shows the empty state).
- **Presets**: `ReservationReportRequest::MODES` lists Today, This week (Monday–Sunday), This month (default),
  Last month, This year and Custom; Yesterday and Specific date stay valid for old links but have no button.
  `ReservationReports::period()` resolves them on the Manila date and returns UTC bounds (end exclusive).
- **Query budgets**: the report queries are unchanged (reservations at most 14, collections 18, events 15, and
  the count does not grow with data). The Reservations page links to Collections instead of running the
  collections reconciliation.
- **Charts**: `x-ui.chart-columns` and `x-ui.chart-line` draw axis titles; `x-ui.chart-data` renders the
  collapsible "View data" table from the presenter's `table`. Draw-in motion and reduced motion are in
  `motion.css`.
- **Print** (`reports.css`, `report-print.js`): a named A4 page (`@page report`), so certificate printing is not
  affected; the sidebar, topbar, filters, buttons and pagination are hidden; before printing every chart is
  drawn and every "View data" table opened, and closed again afterwards.
- The 06F Activity log page was replaced in 06G (next section).

### Activity log and smart search (06G)

- **Writing**: `ActivityRecorder` is the only writer of `audit_logs` (append-only; the model still blocks update
  and delete). It sets `category` from `App\Support\ActivityEvents` (event names, categories, labels in one
  place) and, for sign-in events only, the IP address and user agent. `ConfigurationAudit`,
  `OfficeHoursSessions` and `ResidencyProfileChanges` write through it. Sign-in events come from Laravel's auth
  events through `App\Listeners\RecordSecurityActivity` (Login, Logout, Failed, Lockout, PasswordReset,
  Verified); the reset-link request, CSV exports and certificate downloads are recorded by their controllers.
  Never stored: passwords, hashes, tokens, session ids, QR payloads, IoT keys. Typed emails are masked
  (`App\Support\Mask`).
- **Reading**: `ActivityFeed` builds one `UNION ALL` timeline from reservations, status histories, QR tickets,
  generated documents, check-ins, payments, residency reviews and `audit_logs`, ordered by time, priority, source
  and id, then joins the actor, resident and service once. Period, category, admin, resident and free-text
  filters are applied in SQL, so pagination is exact. `ReservationActivityTimeline` still serves the per-request
  timeline on the request page. `Reservation::snapshotResidentNameSql()` gives both read models the resident
  name saved at submission.
- **Page** (`admin.activity-log.index`, `admin/activity-log/index`): `FilterActivityLogRequest` (presets Today,
  Last 7 days, Last 30 days, This month, Custom; none means all time), `ActivityLogPagePresenter` (presets,
  chips, options, range), `ActivityEntryPresenter` (one entry: labels, Manila times, actor, target link,
  summary, before/after rows, IP and device for sign-ins). The sign-in problems card uses
  `AuditLog::signInProblemCounts()`. `activity-log.js` shows the loading state.
- **CSV** (`admin.activity-log.export`): `ActivityLogCsv` streams the filtered feed in chunks of 500 with a UTF-8
  BOM, Manila times and `SpreadsheetCell::text()` formula protection, and records `csv_exported`.
- **Search**: `admin.search.suggest` (JSON, at most 5 per group, throttled 60 per minute per admin, never
  recorded) and `admin.search.index` (the "See all results" page). `GlobalSearch` uses
  `Reservation::scopeMatchingSearch()` and `User::scopeMatchingSearch()` with escaped `LIKE` patterns
  (`App\Support\SearchTerm`, 100 characters at most) plus a fixed list of pages; `SearchResultsPresenter`
  shapes rows and masks contact details. `global-search.js` is the combobox (debounce, abort, keyboard,
  recent searches in `localStorage`, Ctrl+K and `/`, phone sheet); its pure parts are in
  `global-search-helpers.js`.

### Navigation

The Office hours sidebar entry was removed; office hours stay on the schedules page (`#office-hours`), and the
dashboard and schedules links still land there. The certificate print page renders inside the shell.

## Middleware — access (`app/Http/Middleware`)

Role, active account, residency approval and IoT device authentication are
enforced by middleware on the routes, plus ownership checks in queries.

### Admin and resident interaction (08D)

Every event has one place that tells the other side. `NotificationStore` is the only writer of the notifications
table; the unique recipient and event key makes a repeated event harmless.

- **Correction loop**: a "Profile corrections requested" or "Rejected" decision stores `fields_to_fix` and a
  `profile_snapshot` on `residency_reviews`. The resident corrects the profile (the fields are highlighted) and submits
  it (`ResidencyResubmissions::submit()`); the status returns to Pending with a `residency_resubmissions` row. The
  reason a resident waits (`ResidencyPendingReason`: new, changed after approval, resubmitted, review requested) is
  derived, never stored twice. `ResidencyProfileChanges::sinceReview()` compares the snapshot with the profile now.
  A decision can be answered once; after a rejection the next request is possible 24 hours after the previous one.
- **Rejection never cancels a request.** `Reservation::ofRejectedResidents()` feeds the Needs action item and the
  Requests filter, both request pages show a banner, and `QrTicketVerifier` adds `residency_warning` for the admin
  window only. The device outcome, its payload and its timing are unchanged.
- **Messages**: `message_threads` has one row per request or per residency (`thread_key` is unique) with the newest
  message id and the last id each side has read, so unread counts need no row per reader. `messages` is append-only.
  The office is one side: one admin reading or answering clears it for all. A request's conversation closes when the
  request leaves the active statuses. Limit: 10 messages in 10 minutes per person and conversation.
  `message-thread.js` asks for newer messages every 30 seconds while the page is visible; the route is in
  `BACKGROUND_ROUTES`. Only links to this website become links (`MessageText`).
  Messages of one sender within 5 minutes share one name and time, and days are separated in Philippine time:
  `MessageThreadPresenter::groupedRows()` does it for the page and `message-thread-helpers.js` for live messages, so a
  change of the rule belongs in both. Each role has a Messages page; its menu number comes from
  `User::waitingConversations()` through the notification summary.
- **Important notices**: `notifications.important` opens once as a pop-up on the resident's next page
  (`partials/resident-notices`) until `acknowledged_at` is set by closing it, opening it, or opening the page it is
  about. A newer notice about the same request or residency replaces an older one that was never seen.
- **Emails** (`ResidentEmails`, `BrandedEmail`, `EmailContent`): queued in the `emails` database queue after the
  transaction commits and sent by the scheduler; a failure is logged and never breaks the action. Essential emails are
  always sent, including account deactivated and active again. Reminders and office-message emails follow the resident's preferences, carry `List-Unsubscribe`, and
  are limited to one per conversation per 15 minutes and 5 per resident per 24 hours. The verification and password
  reset emails use the same layout and are sent immediately.

### Printing before arrival, pickup plans, missed and reopened requests (08D-4A)

- **What may stop a print**: only `GeneratedReservationDocuments::finalizeBlock()`. The request must be Approved or Ready
  for Pickup; `paymentLock()` applies to a resident with "Pay first before printing" and to a certificate with payment
  fields (`PaymentFields`, by field name or label; payment text drawn into the PDF itself cannot be detected); an Approved
  request also needs its required files and answers, and the officials must be set. A check-in is not needed.
- **Release** has its own rules in `ReservationTransitions::releaseBlock()`: payment, check-in and a certificate.
  All status changes of the status form and "Mark all Ready" go through `ReservationTransitions`.
- **`CertificatePrints`** prepares the certificate when there is none, records every print (`certificate_printed`) and sets
  `printed_at` once. `printAll()` joins at most 50 certificates in one PDF (`CombinedPdf` imports each finished page as it
  is); one that fails stays on the list. `void()` runs in the transaction that ends a request (missed, cancelled, closed
  day, closed without release, rejected). A voided row and its file stay; `Reservation::document()` is the one that is not
  void, and a unique virtual column allows only one of those.
- **Print today** (`PrintQueue`, `PrintDay`, `PrintQueuePresenter`): the main list is for residents who confirmed, booked
  less than 24 hours before, or are checked in. Everybody else is under "others" with the reason. It only suggests.
- **"Will you come?"** (`PickupPlans`): asked by the day-before reminder for bookings made 24 hours or more before the
  session, answered until the session's booking cutoff. "I can't make it" never cancels. Another pickup day
  (`reservations.pickup_date`, open days within 14 days, once) is a note: the session and its capacity do not change, and
  `expected_date` / `visit_ends_at` are used by the print list, reminders and "missed". When the office closes that day,
  `closeChosenDays()` tells the resident, who may choose again.
- **Reopen**: see "Fixing mistakes" below. The status map (`ReservationStatus::allowedNextStatuses()`) is
  unchanged: reopening is its own action, not a choice in the status form.
- **Reports**: `ReportQueries::events()` counts Printed, Released, Payments, Pickup day changed, Missed, Reopened and Voided on
  the day each happened (Manila), in one query. Requests by status always use the current status.

### Fixing mistakes (08D-4B)

Every fix is one action with a required reason, in one transaction, recorded in the Activity log and told to the resident.

- **Correct details / Reprint** (`CertificateCorrections`, `SavedDocumentFields`): from Under Review until 30 days after
  release. Values are checked with the rules saved with the request. If a certificate exists it becomes void and a new
  one, with today's issue date, is made in the same transaction; a failure changes nothing. Status, arrival, payment and
  QR ticket stay. A new copy must be printed before the release.
- **Return for correction** (`ResidentCorrections`): Under Review -> Pending with a message
  (`reservations.correction_requested_at`, `corrected_at`). A resident can edit any Pending request of their own; personal
  details always come from the profile. A replaced file keeps its row (`replaced_at`) and stays private.
- **Reopen** (`ReopenRequests`): within 30 days. Rejected -> Under Review; cancelled by the office or a closed day -> the
  earlier status (both need a session that is not over, closed or full); missed or closed without release -> Ready for
  Pickup (no slot). Blocked for a deactivated account or another open request for the same document.
- **Pickup day set by the office** (`PickupPlans::setDay()`): uses the same columns as the resident's own choice, so
  Print today and the day-before reminder follow it.
- **Void a payment** (`ReservationPayments::void()`): own password and reason, only before release. `payment()` is the
  valid one, `voidedPayments()` the others; the unique `valid_reservation_id` allows one valid payment per request.
- **Reports**: void payments are in no total. Void certificates are listed and marked in Finalized PDFs but not counted;
  the reconciliation check covers both.

### Idle sign-out (08C)

`SignOutWhenIdle` (web group) ends a session after `accounts.idle_minutes` (30) without real activity, records
`signed_out_idle` and sends the person to the sign-in page; background and JSON requests get a 401 JSON answer.
Page requests, form posts and search suggestions (sent only while someone types) are real activity. The routes in
`BACKGROUND_ROUTES` are timers and never extend the session: notification summary, open conversations, email verification status, IoT
dashboard data, IoT scanner polling and the idle check itself. While an admin's own scanner lease is live
(`IotScannerSessions::owns` and `live`, read only) the session is kept; when the lease ends the 30 minutes start.
`idle-timeout.js` shows the warning two minutes before the end in every tab. It only asks the server
(`GET /session/activity`) or extends (`POST`); the server decides. A new timer route must be added to `BACKGROUND_ROUTES`.

### Sign-in limits

Five attempts per minute per email and IP address, and 30 failed sign-ins per 10 minutes per IP address for any email
(`SignInLimiter`, values in `config/accounts.php`). Only failures count, because the barangay hall may share one
address, and a successful sign-in does not reset the count. A block answers 429 with `Retry-After` and is recorded
once as `login_throttled`.

## Operations: admin rescue and account cleanup (08C)

`smartbarangay:admin-password` and `smartbarangay:admin-status` use `AdminAccountAccess` and run only from an
interactive console. `smartbarangay:cleanup-unverified-users --execute` runs daily at 02:00 and adds one Activity log
row with counts only. See `docs/DEPLOYMENT.md`.

## Operations: reporting check and address recompute

The admin reports work without any setup and always include every recorded
request, payment, check-in and document as stored (06F-2 removed the old
exclusions manifest; any file left at its former path is ignored). Each report
page and CSV says "All recorded requests are included." A report shows no
totals only if its own totals fail to add up inside one read snapshot
(`ReportQueries::RECONCILIATION_FAILED`), a safety check against wrong
totals, not a filter. `php artisan smartbarangay:reporting-check` is read-only: it
states "All records are included.", checks the report columns, runs the four
reports for the period and names any reconciliation failure without printing data.
`php artisan smartbarangay:recompute-addresses` recomputes the recorded address
of residents who chose a sitio (for example after the duplicate-street rule).
It is a dry run that prints counts only; add `--execute` to save. It changes
only `users.address`, never residency, request snapshots or certificates.

## Operations: attention center and scheduled notifications

`App\Services\AdminAttention` is the one source for the admin "Needs your
attention" panel, the login popup, the nav badges and the daily summary. Every
count comes from a model scope; counts are computed once per request.
Two scheduled commands (in `routes/console.php`, Asia/Manila time,
`withoutOverlapping`) create notifications and never
change status, payment, check-in or QR use:

- `smartbarangay:admin-daily-summary` at 07:00: one "Daily Summary" per admin
  per day, only when something needs action. It says how many certificates to print.
- `smartbarangay:resident-reminders` at 18:00: "Appointment Tomorrow" (also by
  email, unless the resident turned reminders off; it also asks "Will you come?"),
  "Pickup Day Tomorrow" for another chosen day, and "Document Waiting for
  Pickup" (in-app only) reminders, at most once per request.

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

## Unsaved changes and drafts

- `resources/js/unsaved-guard.js` (pure rules in `unsaved-helpers.js`) watches each `form[data-unsaved="Section name"]` on its
  own. The starting point moves with whatever scripts set until the person first uses the form; after that only a real
  difference counts. The document designer joins with `watchUnsaved()`.
- Sending a form never asks about that form. Another unsaved form, or a link, search or Logout, asks in the app's confirm dialog.
  Do not add a `beforeunload` handler anywhere; a JS test checks this.
- `data-draft="name"` also keeps a copy in `localStorage` (`sb-draft:<user id>:<path>:<name>`, 24 hours, never hidden fields,
  passwords or files) and `x-ui.draft-banner` offers it on return. A submitted draft is deleted when the next page shows a
  success toast, so a save must redirect with `status`. A resident's document answers are private and get no draft.

## Office hours and sessions (04b)

- `office_hours` holds one row per open weekday and session (`morning` | `afternoon`; times, capacity
  1–500; unique weekday + session). `App\Models\OfficeHour` has the defaults (Mon–Fri, 08:00–12:00 and
  13:00–17:00, 20 people) shown until the first save. The morning starts before noon and the afternoon at
  noon or later, so a time range names one session.
- `App\Support\SameDayBooking` is the one rule for when booking a session of today closes: when it starts (the default),
  0 to 480 minutes before it starts, or 30 to 480 before it ends. An admin sets it on the Schedules page; it is stored in
  `barangay_settings` (`same_day_booking`, for example `before_end:60`). `ScheduleAvailability` uses it for slots, days
  and the locked check on submit, and `Schedule::acceptingBookings()` is the same rule in SQL, so change both together.
  "Before it ends" needs at least 30 minutes, and the card warns under 60. Residents see a note on a session that
  closes in less than an hour. It never affects another day. Minutes longer than a session are refused on save; a shorter hand-made slot simply
  closes when it starts.
- `App\Services\OfficeHoursSessions` turns office hours into `schedules` rows with `source = office_hours`,
  from today through the last bookable date. Dates that already have a slot with no source (made by hand, with
  "Open this day", or moved to another date or time with Edit) and sessions that already started are skipped, and
  nothing is added on a closed date. `save()` (admin card, `SaveOfficeHoursRequest`) also reconciles future sessions,
  on closed dates too so that a reopened day has the right hours: without any request they are updated or removed;
  with requests they keep their times and their capacity never drops below active bookings. A session the office no
  longer offers stays on when it has active bookings, and is turned off when it has only finished or cancelled
  requests; it opens again when the office offers it again. Requests are counted with a locking read.
- A session with active bookings is never turned off: `ScheduleCalendarChanges::setSessionActive()` refuses it under the lock and
  the day panel disables the button (`Schedule::bookedLockMessage()`). "Close this day" is the way to stop a booked day.
  `fill()` only adds missing sessions, so per-day capacity edits and turned-off sessions survive it.
- Before saving, `impact-confirm.js` asks `PUT admin/schedules/office-hours/impact` (same Form Request, changes nothing).
  `OfficeHoursSessions::impact()` walks the same days as `sync()` (`managedDays()`), so the dialog and the save agree. No booked
  session affected: 204 and no question. Without JavaScript the form saves directly.
- `OfficeHour::isSpecialTime()` marks a session the office hours do not offer on that weekday ("Special hours on this day", resident
  step 3 and the admin day panel). `keptTimes` in `ScheduleCalendar::month()` puts the lock on booked days that kept their times.
  The run's audit row has the old and new office hours in one line and `locked_days`.
- `smartbarangay:sync-office-hours` runs `fill()` daily at 00:30 Asia/Manila (`routes/console.php`,
  `withoutOverlapping`); it is idempotent and prints its count. Admin saves write one
  `synced_office_hours_sessions` audit row; the command writes none (audit rows need an admin).
- Labels: `Schedule::timeLabel()` gives "Morning, 8:00 AM – 12:00 PM" when the times match a session,
  otherwise the time range (`OfficeHour::sessionNameFor()`, one query per request). Residents see it in the
  wizard, confirm step, request pages, QR tickets, reminders and the dashboard (`appointment_time_range`).

## Admin calendar

- `GET admin/schedules/calendar` (`ScheduleCalendarController@index`) is the only Schedules page (the
  old "All sessions" list and form were removed). `ShowScheduleCalendarRequest` reads
  `month=YYYY-MM` (a wrong value or one more than 24 months away falls back to the current month) and
  `date=YYYY-MM-DD` (ignored outside the month; defaults to today in the current month).
- `App\Services\ScheduleCalendar` holds the admin-only data: `month()` (Monday-first weeks, per day: active
  slots, places, booked, status from `ScheduleAvailability::dayStatus()`, the closure from
  `closingClosures()`, "need action" count; 3 queries), `daySlots()` (each slot's requests split into booked
  = occupying and other, with its `SessionState`: Off only when an admin turned it off; today's sessions are In
  progress, Ended or Booking closed by `SameDayBooking`; 4 queries), and `needsAction()` / `needsActionCount()` (active requests from today
  on whose date is closed or whose slot is inactive; scopes `Reservation::needingScheduleAction`,
  `Schedule::withActiveBookings`, `Schedule::onDates`). Resident names never enter `ScheduleAvailability`.
- The day panel: close the day (`closures.store`, error bag `closeDay`), reopen a single-day closure
  (`closures.destroy`), open a weekly-closed day (`open-days.store`), change capacity for the day
  (`PATCH schedules/days/{date}/capacity`, bag `dayCapacity`, never below active bookings, only sessions that still take bookings), open a
  non-office day with Morning and/or Afternoon (`POST schedules/days/{date}/sessions`, bag `openSessions`,
  source null), and turn a session on or off (`schedules.status`). Multi-day ranges are shown, not split.
- Closing days (`ClosedDayBookings`, called by `addClosure()` and by `removeOpenDay()` when a weekly closure applies again)
  cancels every active booking on the dates in the same transaction: office-cancelled history with the reason (at least 10
  characters when somebody is booked), pending cancellation requests closed, one important notice and one essential email per
  resident. Requests with a payment or a check-in, or whose session already ended, stay in Needs action. A printed certificate becomes void.
  Residents who chose to pick up on a closed day are told by `PickupPlans::closeChosenDays()`.
  `closures.impact` and `open-days.impact` return the list for the confirm dialog (204 = nobody booked) and change nothing.
  Deleting a closure does not bring cancelled requests back.
- "Book again" (`GET resident/reservations/{reservation}/book-again`, owner and Cancelled only) puts a draft in the wizard
  session (`BookAgainDraft`): same service, old answers. Unchanged questions, requirements and fee go straight to the schedule
  step, otherwise the answers are reviewed first. Files are attached again. `store()` checks every normal rule.
- `AdminAttention` item `schedule_action` counts the same "needs action" requests and links to the calendar.
- Below 576px the grid becomes an agenda list (`resources/css/calendar.css`).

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

## UI foundation (06B-2: Direction D "Warm Civic")

The whole signed-in app is drawn from `docs/design/direction-d.html`, the chosen mockup: its tokens,
components, popups, motion and the smooth light/dark change. The earlier stylesheets were removed in 06B-2
(the list is in the 06B-2 report). Plus Jakarta Sans, the "Bahay Check" logo, and the wordmark "Smart" in
primary blue with "Barangay" in gold. Dark mode is `html[data-bs-theme="dark"]` (the account preference, or
`localStorage` for guests).

### Spotlight and page banners

- `surfaces.css`: the glossy surface of every card, in one list (`--ds-gloss` for cards, `--ds-gloss-tile` for
  small boxes inside them). A new card class is added to that list instead of getting its own background.
- Day and night: `App\Support\DayPart` (6 AM to 6 PM, Philippine time) sets `html[data-daypart]`. `x-ui.sky-light`
  draws the sun or the moon with it, and `.scene-sky` gives the words on a night sky the dark palette.
- `x-ui.nothing`: one calm line for an empty part of a card; a whole empty list uses `x-ui.empty-state`.
- `spotlight.css` + `spotlight.js`: the soft gold light that follows the mouse. Add `u-spot` to a card
  (`x-ui.card`, `x-ui.stat` and `x-ui.notice` have it already) or `data-ambient` to a banner; dashboard table rows
  get it on their own. `--spot-wash` gives a card a fixed tint, `--spot-size` the size of the light. Big content cards light
  up only at the edge near the mouse, never behind the text. It follows
  only a mouse, never touch, and nothing moves under `prefers-reduced-motion`.
- `x-ui.card` has a soft blue and gold top edge and takes `icon="…"` for the tile beside its heading;
  `rv-facts is-tiles` shows label and value pairs as small tiles in a wide card.
- `partials/auth-scene`: the animated Calayo shore on the blue panel of every account page.
- `x-ui.page-hero`: the banner on top of a page (label, title, one line, optional pill, actions and drawing).

### Tokens (`resources/css/tokens.css`)

Every colour, radius, shadow, space, type size and motion value is a `--ds-*` custom property copied from the
mockup's `:root` and dark blocks (the mockup name is in the comment where it differs). Groups: surfaces and
text, primary / accent / danger, wordmark (`--ds-brand-blue-text`, `--ds-brand-gold-text`), glossy surfaces
(`--ds-gloss`, `--ds-gloss-tile`, `--ds-shine`, `--ds-sheen`, `--ds-stars`), sidebar (`--ds-side-*`), request status
(`--ds-st-*-{fg,bg}`), availability (`--ds-av-*-{fg,bg}`), charts (`--ds-chart-grid`, `--ds-c1`…`--ds-c7`), logo,
radius (`xs` 10, `sm` 14, default 16, `lg` 22, `input` 14, `pill`), shadows, spacing, type and motion
(`--ds-ease`, `--ds-ease-spring`, `--ds-ease-reveal`, `--ds-dur-*`, `--ds-stagger`, `--ds-lift`, `--ds-rise`).
`tests/Js/design-tokens.test.js` checks that every text pair passes AA (4.5:1) and every chart colour reaches
3:1 in both themes. A short, labelled block at the end of `:root` keeps the few older names that the frozen
stylesheets (`landing.css`, `auth.css`, `qr-verification.css`) still read; the app's own files never use them.

### CSS files (`resources/css/app.css`, in this order)

| File | What it holds |
| --- | --- |
| `document-designer.css`, Bootstrap, `tokens.css`, `base.css` | vendor, tokens; page type, forms, alerts, tables (mockup `.tbl`), modals, focus ring, skip link |
| `qr-verification.css`, `landing.css`, `auth.css` | frozen or protected pages, before the system files so their cascade is unchanged |
| `layout.css` | shell: sidebar, topbar, search, bell, avatar, resident bottom bar, pagination, print |
| `components.css` | wordmark, badges, buttons, theme switch, cards, stats, empty states, notices, toasts, confirm dialog, attention popup, tables, fields, option cards |
| `motion.css` | reveal and stagger, lift, press, chart draw-in, toast slide, theme cross-fade, reduced motion |
| `utilities.css` | small layout helpers (`u-grid-2`, `u-stack`, `u-row`, `u-num`, `min-w-0`) |
| `dashboard.css` | Admin dashboard (screen 1) and Resident Home (screen 4) |
| `requests.css` | Admin request list and details (screen 2), the shared `rv-*` pieces (chips, option cards, action bar, back link, files, wizard card, history timeline) and conversations (`msg-*`) |
| `resident.css` | resident pages from 06D (`rr-*`): wizard header and steps, My Requests cards, request details, QR ticket list and page, the bottom-bar Account tab |
| `calendar.css` | Admin schedules calendar and the resident schedule step (screen 4) |
| `reports.css` | report filters, chart cards and tables (screen 3), the Activity log (`al-*`) |
| `search.css` | top-bar smart search (`gs-*`) and the search results page |
| `admin.css` | residents, activity log and the admin rules still shared by other pages (services and sitios moved to `setup.css` in 06C) |
| `account.css` | profile (`pf-*`), settings (`sg-*`), residency notice |
| `notifications.css` | bell menu, notifications page and the live update banner (`nf-*`) |
| `document-builder.css` | document builder body and panels (no `!important`) |
| `setup.css` | Service setup (`sv-*`: list, steps, checklist, rows, field form, preview, review), sitios (`st-*`) and the certificate print page |

Public pages (landing, sign-in, register, password) keep their earlier sizes through `:where(body:not(.sb-app))`
rules in `base.css`; the app body has the `sb-app` class. No `!important` is used, except in the mockup's own
theme cross-fade and reduced-motion rules (`motion.css`), which must win over every transition.

### Shell (`layouts/authenticated.blade.php`, `layout.css`)

- Sidebar from `config/navigation.php`, rendered by `x-app-navigation` (groups, `aria-current`, badges from
  `AttentionComposer`). Full sidebar at 1200px and wider, an icon rail from 992px, an off-canvas drawer below.
- Topbar: page title, the Admin smart search (06G combobox; it falls back to a GET form to `admin.search.index`), theme switch,
  bell and the avatar. Residents also get the bottom bar on phones and tablets.
- Account menu (`x-account-menu`, 06B-3): the topbar avatar and the sidebar user card open the same dropdown
  with Profile / Account Settings, Settings, Public website and Logout. On phones the resident bottom bar's
  Account tab opens it too (06D). The sidebar keeps only page links and
  scrolls on its own, so the user card never covers an item.
- Page titles and headings use the sidebar label of the page (Requests, Schedules, Residents, …); details pages
  use the record (Request #id, the resident's name) with the list as breadcrumb.
- Content width: `.app-main` fills the space beside the sidebar with the same padding as the topbar.
- After the shell: the toast region (`#ui-toasts`), the confirm dialog and, for Admins, the attention popup.

### Components (`resources/views/components/ui/`)

| Component | Props | Notes |
| --- | --- | --- |
| `x-ui.button` | `variant` (primary, secondary, ghost, danger), `size`, `href`, `icon`, `iconOnly`, `loading`, `type` | pill buttons; loading sets `aria-busy` |
| `x-ui.card` | `title`, `subtitle`, `headingLevel`, `headingId`, `padded`; slot `actions` | mockup `.card`; an empty `actions` slot is not drawn |
| `x-ui.stat` | `label`, `value`, `icon`, `note`, `formatted`, `prefix`, `decimals`, `compact` | KPI card; the number counts up once in view; `compact` puts the icon in a tile beside the number |
| `x-ui.status-badge`, `x-ui.availability-badge`, `x-ui.badge` | enum or `tone` + `icon` | label, icon and colour together, never colour alone |
| `x-ui.notice` | `severity`, `icon`, `title`, `count`, `reason`, `href`, `action` | attention items |
| `x-ui.timeline-item` | `title`, `icon`, `tone`, `index`, `current`, `currentLabel`, `time`, `datetime` | one row of a `.rv-timeline` history; only the row with `current` is emphasized, in either list order |
| `x-ui.toast` | `message`, `title`, `tone` (success, error) | `role="status"` or `role="alert"`; errors stay until closed |
| `x-ui.confirm-dialog` | – | one native `<dialog>`; a form opts in with `data-confirm` (`confirm-dialog.js`) |
| `x-ui.chart-card`, `x-ui.chart-columns`, `x-ui.chart-bars`, `x-ui.chart-donut`, `x-ui.chart-line` | `title`, `subtitle` / `chart`, `label` | inline SVG charts from `ReportChartPresenter`; `role="img"` with every value in the label |
| `x-ui.chart-data` | `table`, `summary`, `caption` | the collapsible "View data" table under a chart (06F); opened for printing |
| `x-ui.empty-state`, `x-ui.illustration` | `title`, `icon`, `illustration` | mockup drawings, from tokens |
| `x-ui.table`, `x-ui.field`, `x-ui.option-card`, `x-ui.action-bar`, `x-ui.page-header`, `x-ui.section` | as before | |
| `x-ui.setup-steps`, `x-ui.setup-checklist` | `setup` (a `ServiceSetupPresenter`) | the four-step Service setup header and the side checklist (06C) |

Shared non-`ui` components follow the same look: `x-status-stepper` (the mockup status timeline, or a
five-segment bar with `compact`), `x-file-chip` (a file row), `x-attention-panel`, `x-app-icon` (the
mockup's single-path icons). Components never query.

### Popups and motion

- Toasts: every flash (`session('status')`) and the first validation error render as server-side toasts, so
  they exist without JavaScript; `toast.js` slides them in and out (success hides after 4.2s, hover or focus
  pauses it). Live notifications use the same toast (`showToast()` from `notification-live.js`).
- Confirm dialog: `confirm-dialog.js` stops a `data-confirm` form, opens the dialog, and submits the same form
  on Confirm. `data-confirm-from="#select"` takes the texts from the chosen option (residency decisions). A hidden field with `data-confirm-value` gets its value only on Confirm, so a confirmation the
  server requires (`confirm_mark_missed`, `confirm_office_cancel`) is given in the
  dialog; a `<noscript>` checkbox asks for it without JavaScript. Every destructive Admin action uses it:
  deactivate/reactivate account, close a day, reject, mark as missed and
  cancel by office. Bootstrap modals (ready for pickup, cancellation, requirement removal, attention popup)
  use the same tokens.
- Steppers (`.ui-stepper`, `stepper.js` with `stepper-helpers.js`): −/+ buttons beside a number input, clamped
  to its `min`/`max` (Schedules "Change capacity").
- Motion (`motion.css`, `app-shell.js`, `motion.js`): reveal with stagger (`data-reveal`, `data-reveal-group`),
  hover lift, press, count-up (`data-count`), chart draw-in (`.chart.drawn`), toast slide and the 350ms theme
  cross-fade (`html.theme-switching`). With `prefers-reduced-motion: reduce` all of it is off.

### Adding or changing a page

1. Extend `layouts.authenticated`; pass `pageHeading`, `roleLabel` and `navigation` as the other controllers do.
2. Build the page from `x-ui.*` components; put page-only rules in the matching page file above, with
   `--ds-*` tokens only.
3. Check 1440, 1024, 768, 390 and 320px in light and dark.

## IoT module (separate and frozen)

The ESP32-CAM scanner API (`/api/iot`), its controllers, services, models,
middleware, config, views, JavaScript, firmware and tests, together with
`QrTicketVerifier` and the admin QR verification page, form a separate module.
It is frozen and excluded from the structure rules above; change it only when a
prompt explicitly says so.
