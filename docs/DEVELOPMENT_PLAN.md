# SmartBarangay development plan (defense preparation)

No new features by default. Each phase arrives as a `prompt-XX` task on its own
`prompt-XX-name` branch and covers cleanup, polish and fixes only, unless its
prompt explicitly allows more (see `AGENTS.md`).

## Current order

| Phase | Name | Scope | Status |
| --- | --- | --- | --- |
| 01 | Defense hygiene | | in review |
| 02 | AGENTS.md workflow rules | Branch, review, IoT-frozen and landing-page rules; this plan | done |
| 03a | Booking safety and pickup flow | One active request per service, Cancel by office, past-appointment filter, early-visit and schedule-deactivation warnings, pay before print, pickup checklist, Ready for Pickup resident wording, office cancel reason for the resident | done |
| 03b | Accounts, notifications, policy notices and live updates | Account/residency notifications, residency banner and profile note, register notice and privacy consent, /privacy draft notice, wizard "What happens next", Completed waits for the certificate, live notification summary and toasts | done |
| 03c | Sitio list and dropdown | Adds a migration (sitios table, resident_profiles.sitio_id, users.privacy_consented_at); admin Settings > Sitios, sitio dropdown, resident_sitio certificate field, stored privacy consent | done |
| 03d | MVC cleanup for code review | Queries into model scopes, views receive prepared data (composers, accessors), Form Requests, dead code removed; docs/ARCHITECTURE.md | done |
| 03e | Reports fix, Sitios page and clean addresses | Optional reporting manifest, plain report wording, duplicate-street rule and recompute-addresses command, admin resident address layout, Sitios page (alphabetical order, Rename / Deactivate / Delete with confirmations, stacked rows on phones) | done |
| 03g | Attention center, notices and notifications | Admin "Needs your attention" panel, once-per-session login popup and nav badges, residency review box (old → new fields), notification categories (Reservations, Accounts, Follow-ups, System), contact-number and profile-photo admin notices, resident dashboard attention items, `smartbarangay:admin-daily-summary` (07:00 PHT) and `smartbarangay:resident-reminders` (18:00 PHT) | done |
| 03 | Calendar scheduling backend | Adds a migration (schedule_closures, schedule_open_days). Date and weekly closures, open days, slot generation, one availability service (booking window 60 days, Few left rule), booking revalidation; minimal forms on the Schedules page | done |
| 04 | Admin calendar | Admin calendar page (month grid, day panel, agenda below 576px), day actions reusing the 03 routes, "needs action" list and attention item; no migration | done |
| 04b | Simple scheduling | Adds a migration (office_hours, schedules.source). Office hours set once (open days, Morning/Afternoon sessions, people per session, optional per-day number); sessions created automatically for the booking window and by `smartbarangay:sync-office-hours` (00:30 PHT); "Holidays and closed days" card; day panel: close/reopen, change capacity, open a non-office day, turn a session on/off; the generator, slot length, weekly-closure and open-day forms and the Calendar tools panel removed; residents see "Morning, 8:00 AM – 12:00 PM" | done |
| 05 | Resident calendar picker | Wizard step 3 becomes a Monday-first month calendar (`month` / `date` query, Prev/Next inside the booking window, status text on every day, closed reason, today marked) and big session cards with places left; a list of open days below 576px; a stale choice returns to its month; old date filter and pagination removed; no migration | done |
| 06A-1 | Design directions and logo options | Static mockups in `docs/design/` (directions A–C, then D "Warm Civic"); three logo options; nothing used by the app | done |
| 06A-2 | Design foundation | Direction D tokens (light and dark, AA-checked), Bahay Check logo files, shared `x-ui.*` components replacing the old duplicates, motion utilities, the new sidebar groups (Daily work, Settings, Insights, System) with an icon rail and a Reports submenu, CSS split into base/layout/components/motion/utilities; page content not redesigned; no migration | done |
| 06A | UI pass: builder and previews | | planned |
| 06B | Admin daily work | Direction D admin dashboard (greeting, attention, four stats, today's appointments, quick actions); request list with search, status chips with counts, service and date filters, table on desktop and cards on phones; request details with one main action, the pickup checklist, side cards and a "More actions" area (mark missed, office cancel, reject); schedules and residents restyled; logo `?v=` cache-busting; presenters in `app/View/Presenters`; no migration | done |
| 06B-2 | Port Direction D to the whole app | The core CSS rebuilt from `docs/design/direction-d.html` (tokens, shell, components, motion) and the old stylesheets removed; admin dashboard, request details, reports (four inline SVG charts from the report services, `ReportChartPresenter`), Resident Home and the schedule step drawn from the mockup; toasts for every flash and live notification, the confirm dialog, bell menu and theme cross-fade; the gold "Barangay" wordmark; no migration | done |
| 06B-3 | Polish pass from the team's review | Page titles use the sidebar names; one full-width content area; account links in an avatar menu (topbar and sidebar card); compact stats; residents list with a Filters panel and removable chips; resident details header and two columns; schedules day panel without nested scroll, with steppers; every destructive Admin action through the shared confirm dialog; no migration | done |
| 06C | Settings & documents | Services list as cards (readiness, search, request count); a guided four-step Service setup (Details & fee → Requirements → Document → Review & publish) with an activation warning only and a sample certificate preview; requirements, document overview, field form and layout designer (steppers, zoom, snap, sample data) redesigned; sitios with search, badges and resident counts; print page inside the shell; the Office hours sidebar entry removed; one typography and text-layout source for the designer canvas and the generated PDF (bundled DejaVu fonts, `config/certificate.php`); no new route, no migration | done |
| 06C-2 | Officials, designer heading, sitios | A "Barangay officials" card in admin Settings (Punong Barangay and Barangay Secretary names, required, max 120, audited) stored in the new `barangay_settings` table (one additive migration, `2026_12_07_000040_create_barangay_settings_table`); three designer system fields (Punong Barangay name, Barangay Secretary name, Prepared by) resolved at preview and finalize time; finalize blocked with a Settings link while a used name is missing, finalized certificates unchanged; the Review step warns; the designer "Select a placed field" heading sits inside its panel; sitios page redesigned (Add/Rename dialogs with a no-JS fallback, table with resident links and status, delete only when unused, filter as you type, phone cards); Liberation Serif not bundled (no offline official copy), DejaVu stays the default; one new route `admin.settings.officials.update` | done |
| 06D | Resident pages and mobile pass | One four-step wizard header (Service → Requirements → Schedule → Review) with Back/Continue, service cards with "Free"/₱ fee, what to bring, search from six services and the active-request reason, a requirements checklist, a review with Edit links per section, upload tiles and "What happens next"; My Reservations and Request Status merged into **My Requests** (active first, then past; Active / Completed / Cancelled or rejected chips; empty state); one request details page (header with one next action, status timeline with the same resident messages, appointment, files, answers, fee and QR shortcut, cancellation through the shared confirm dialog); QR ticket list and ticket page restyled; colored left borders removed; bottom bar Home / My Requests / QR tickets / Account (account menu); the old `resident/request-status` URLs redirect (owner check first); presenters for every resident page; no new route, no migration | done |
| 06E | Notifications and profile redesign | Bell menu (header with unread count and Mark all as read, the five newest with category icon, one-line message, relative time and unread dot, View all, empty state, no nested scroll); notifications page (All/Unread and category chips with counts, Today / Yesterday / Earlier groups, Open and Mark as read per item, Mark all, pagination, empty state per filter); live toasts one at a time and at most three stacked, restyled update banner, same polling rules; attention popup restyled (ordered items, Remind me later, no inner scroll, still never on QR/IoT pages); profile header card and sections that each save on their own (Personal, Address, Contact, Email, Demographics) through the same route and validation, photo preview and removal through the confirm dialog; settings cards with the live theme preview; `NotificationFeedPresenter` and `ProfilePresenter`; no new route, no migration; a System theme was not added (the column holds light/dark only) | done |
| 06F | Reports and reservation logs finish | One Reports layout for Reservations, Collections, Check-ins and Finalized PDFs: header with the report name, a one-line explanation, the range in words, Print and Download CSV; one filter bar (Today, This week, This month, Last month, This year, Custom, removable chips); three or four KPI cards from figures the services already compute; charts with takeaway titles, axis titles, legends and a "View data" table; empty states; tables, sorting, pagination and CSV files unchanged; A4 print with a Barangay Calayo header and no navigation; the Reservations page links to Collections instead of running the collections queries; Activity log in the same layout with date presets, status and admin filters and a timeline table; `ReportPagePresenter` and `ReservationLogPagePresenter`; no new route, no migration | done |
| 06F-2 | Reports always include every record | The reporting exclusions manifest was removed (`ReportingExclusions`, `ReportingConfigurationException`, the `reporting.manifest` config key, the scope-note partial and its composer); reports, charts, KPIs, tables and CSV exports include every reservation, payment, check-in and document; a file at the old manifest path is ignored; `smartbarangay:reporting-check` kept for schema and reconciliation checks; the reconciliation guard keeps its own message; no route, no migration | done |
| 06G | Activity log | Done in 06F | done |
| 06H | Polish | | planned |
| 06I | Code cleanup | | planned |
| 07 | Final QA | | planned |

## Already done

| Work | Summary | Status |
| --- | --- | --- |
| Certificate check-in gate | Finalize, print and Completed require a recorded check-in; the stamped (finalized) PDF is admin-only. | done |
| Mark as missed | One admin action records the missed appointment and cancels the request, releasing the slot. | done |

## Earlier plan entries (kept, not in the current order)

These were in the previous plan and are not part of the order above. They are
kept for reference; a later prompt decides whether they are dropped or merged.

| Old phase | Name | Status |
| --- | --- | --- |
| 02 | Design system foundation | planned |
| 03 | Public website | planned |
| 04 | App shell and dashboards | planned |
| 05 | Module pages | planned |
| 06 | Reports, QR, IoT and auth pages; mobile and dark-mode pass | planned |
| 07 | IoT outputs (LEDs and buzzer) | planned (IoT is frozen) |
| 08 | IoT OLED and device feedback | planned (IoT is frozen) |
| 09 | Final QA and demo | replaced by "Final QA" above |
