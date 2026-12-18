# Ayos ng code ng SmartBarangay

Laravel 12 ang SmartBarangay at sinusunod nito ang normal na MVC ng Laravel. Dito nakasulat kung
saan nakalagay ang bawat klase ng code. Para sa listahan ng bawat screen at feature, tingnan ang
[STRUCTURE.md](STRUCTURE.md).

## Daloy ng isang request

```
Route (routes/web.php)
  → Middleware (naka-login, active, verified, tamang role, approved ang residency)
  → Form Request (validation)
  → Controller (maikli lang: tumatawag sa model o service)
  → Model (data at queries) at, kapag kailangan, Service (rule na sakop ang ilang model)
  → Presenter (labels at states para sa page)
  → Blade view → HTML
```

## Models (`app/Models`)

Nandito ang relationships, query scopes, accessors at maliliit na data methods. Lahat ng filter,
sort, bilang at join ay nasa model, sa likod ng scope na may pangalan.

- `Reservation::scopeFollowup()` ang pumipili ng mga follow-up list ng admin.
- `Reservation::arrival()` ang check-in bilang relationship; ang `appointment_time_range` ang
  gumagawa ng "9:00 AM – 10:00 AM" na label.
- `User::scopeResidents()`, `scopeSearch()` at `scopeInSitio()` ang bumubuo ng listahan ng residents.

## Controllers (`app/Http/Controllers`)

Naka-group sa `Admin`, `Resident`, `Auth` at `Api` (IoT). Maikli lang ang controller: tumatanggap ng
validated request, tumatawag sa scopes o service, tapos view o redirect.

Puwede sa controller ang pagkuha ng isang record gamit ang key, gamit ang relationship para sa
ownership (`$request->user()->reservations()->whereKey($id)->firstOrFail()`), o pag-lock nito sa loob
ng sariling transaction. Bawal ang filter at list queries sa controller.

## Form Requests (`app/Http/Requests`)

Lahat ng input na may higit sa dalawang rule ay may Form Request, halimbawa
`Admin\OfficeCancelRequest` at `Auth\RegisterRequest`. Laging sa server ang validation kahit may
check din sa browser.

## Services (`app/Services`)

Ginagamit ang service kapag isang action ang bumabago sa ilang model sa iisang transaction na may
row lock. Model scopes ang tinatawag nila, hindi raw queries.

- `ReservationTransitions`: pagpapalit ng status kasama ang status history.
- `ReservationFollowups::markMissed()`: lock, review ng hindi pagdating, cancel, history at
  notification sa iisang transaction.
- `ReservationPayments`, `CheckInReservations`, `GeneratedReservationDocuments`,
  `CertificateCorrections`, `ReopenRequests`: bayad, check-in, certificate at pagtatama.
- `QrTicketIssuer`, `QrTicketRenderer`, `QrTicketVerifier`: QR ticket.
- `ScheduleAvailability`, `OfficeHoursSessions`, `ClosedDayBookings`, `ResidentSchedulePicker`:
  schedules at slots.
- `ReportQueries`, `ReservationReports`, `CollectionReports`, `RecordedEventReports`,
  `ReportCsvExports`: queries ng reports at CSV.
- `ReservationNotifications`, `AccountNotifications`, `ResidentEmails`, `MessageThreads`:
  notifications, emails at messages.
- `Iot*`: lahat ng para sa ESP32-CAM scanner.

## Views (`resources/views`)

UI lang ang Blade: walang query, walang `app(...)` at walang business rule. Galing ang data sa:

- controller;
- view composer para sa partials na ginagamit ng maraming page (`app/View/Composers`,
  naka-register sa `AppServiceProvider`);
- model accessors;
- presenter (`app/View/Presenters`): maliit na `final` class na ginagawang labels, links at states
  ang data na na-load na ng controller. Walang query at walang binabago.

Ang reusable na UI ay Blade components sa `resources/views/components`; ang shared design system
components ay nasa `components/ui/`.

## Middleware (`app/Http/Middleware`)

- `EnsureUserHasRole`: Admin o Resident lang; mali ang role = 403.
- `EnsureAccountIsActive`: naka-deactivate = sign out.
- `EnsureResidencyApproved`: resident pages na kailangan ng approved na residency.
- `SignOutWhenIdle`: sign out kapag matagal na walang ginagawa.
- `SecurityHeaders`: security headers sa bawat response.
- `AuthenticateIotDevice`, `LimitIotRequestBody`: para sa IoT API lang.

## Scheduled tasks (`routes/console.php`)

Office-hours sessions (00:30), paglilinis ng unverified accounts (02:00), previews at password
resets, daily summary ng admin (07:00), reminders ng residents (18:00), IoT cleanup, at ang
pagpapadala ng emails bawat minuto. Iisang cron lang sa server: `php artisan schedule:run`.

## CSS at JavaScript

- `resources/css/app.css` ang entry. Ang `tokens.css` ang may kulay, font at spacing (`--ds-*`);
  sumunod ang base, layout, components at ang CSS ng bawat page.
- `resources/js/app.js` ang entry. Isang file bawat feature (halimbawa `landing.js`,
  `forms.js`, `global-search.js`). Ang mga `*-helpers.js` ay walang DOM para ma-test sa
  `node --test tests/Js/`.
- Vite ang nagbu-build papunta sa `public/build`.

## IoT

Hiwalay ang IoT module: ang ESP32-CAM firmware ay nasa `firmware/`, ang device API ay nasa
`routes/api.php` (`/api/iot/v1`), at ang Laravel lang ang nagdedesisyon kung valid ang QR, ang
check-in at ang status. Hindi kumokonekta sa database ang device.

## Tests

- PHP: `php artisan test` (SQLite in memory, hindi ginagalaw ang MySQL).
- JS: `node --test tests/Js/`.
- Format ng PHP: `vendor/bin/pint`.
