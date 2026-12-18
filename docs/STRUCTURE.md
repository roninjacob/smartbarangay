# SmartBarangay – Structure Guide

Guide ito para mabilis mahanap kung saan nakalagay ang bawat feature. Laravel 12 + Blade + Vite ang app;
MVC ang ayos: routes -> controller -> service/model -> Blade view -> JS.

## Mga folder

| Folder | Laman |
|---|---|
| `app/Console/Commands` | Artisan commands (`smartbarangay:*`): create-admin, reminders, cleanup, sync-office-hours, IoT. |
| `app/Enums` | Status at choices (ReservationStatus, PaymentStatus, UserRole, ResidencyStatus, atbp.). |
| `app/Http/Controllers` | Controllers: `Admin/`, `Resident/`, `Auth/`, `Api/` (IoT), at shared sa root. |
| `app/Http/Middleware` | Role, active account, residency, idle sign-out, security headers, IoT device auth. |
| `app/Http/Requests` | Form Requests: validation at authorization ng bawat form. |
| `app/Mail` | `BrandedEmail`: iisang email class para sa lahat ng email. |
| `app/Models` | Eloquent models, kasama ang query scopes (dito ang karamihan ng queries). |
| `app/Services` | Business rules na sumasaklaw sa ilang model (transactions, locks, PDF, QR, reports). |
| `app/Support` | Maliliit na helpers (SameDayBooking, CertificateTextLayout, ActivityEvents, atbp.). |
| `app/View/Presenters` | Inihahanda ang data para sa Blade (walang query). |
| `app/View/Composers` | Data na shared ng maraming view (badges, error pages, follow-ups). |
| `config/` | Settings; sa amin ang `accounts`, `certificate`, `iot`, `navigation`, `reporting`, `scheduling`. |
| `database/migrations` | Schema ng database (may comment sa taas kung anong table). |
| `deploy/` | Deploy script para sa Hostinger. |
| `docs/` | Install, deploy, architecture at itong structure guide. |
| `firmware/` | ESP32-CAM firmware ng QR scanner (PlatformIO). |
| `resources/views` | Blade views: `admin/`, `resident/`, `auth/`, `components/`, `layouts/`, `partials/`, `errors/`. |
| `resources/css` | Custom CSS (tokens, layout, components, bawat page). |
| `resources/js` | Vanilla JS, entry ay `app.js` (Vite). |
| `routes/` | `web.php` (pages), `api.php` (IoT API), `console.php` (scheduled tasks). |
| `tests/` | PHPUnit (`Feature`, `Unit`) at JS tests (`tests/Js`). |
| `public/build` | Output ng `npm run build` (naka-commit para sa hosting). |

## Saan makikita

Format: page/feature → route name → controller@method → service → model → Blade view → JS.

| Feature | Route name | Controller@method | Service | Model | Blade view | JS |
|---|---|---|---|---|---|---|
| Landing page | `home` | `HomeController` | – | `Service` | `welcome.blade.php` (+ `LandingPresenter`) | `landing.js` |
| Register | `register`, `register.store` | `Auth\RegisteredUserController@create/store` | `ResidentIdentity`, `AccountNotifications` | `User`, `ResidentProfile` | `auth/register` | `auth.js` |
| Login / logout | `login`, `login.store`, `logout` | `Auth\AuthenticatedSessionController@create/store/destroy` | `SignInLimiter`, `ActivityRecorder` | `User` | `auth/login` | `auth.js` |
| Email verification | `verification.notice`, `verification.verify` | `Auth\EmailVerificationController` | – | `User` | `auth/verify-email` | `email-verification.js` |
| Residency review (admin) | `admin.users.show`, `admin.users.residency` | `Admin\UserController@show/reviewResidency` | `ResidencyProfileChanges`, `AccountNotifications` | `User`, `ResidencyReview` | `admin/users/show`, `admin/users/partials/residency-form` | `residency-review.js` |
| Residency resubmit (resident) | `resident.residency.review.store` | `Resident\ResidencyReviewController@store` | `ResidencyResubmissions` | `ResidencyResubmission` | `profile/residency-resubmit` | – |
| Request wizard | `resident.reservations.create` → `.service` → `.requirements` → `.schedule` → `.confirm` → `.store` | `Resident\ReservationController` | `ReservationDocumentInformation`, `ReservationFileUploads`, `ScheduleAvailability` | `Reservation`, `Schedule`, `Service` | `resident/reservations/wizard`, `step-1` hanggang `step-4` | `resident-requests.js` |
| My Requests / details | `resident.reservations.index`, `.show` | `Resident\ReservationViewController@index/show` | – | `Reservation` | `resident/reservations/index`, `show` | `resident-requests.js` |
| Admin request list / details | `admin.reservations.index`, `.show`, `.status` | `Admin\ReservationController@index/show/updateStatus` | `ReservationTransitions` | `Reservation`, `ReservationStatusHistory` | `admin/reservations/index`, `show` | `reservations.js`, `confirm-dialog.js` |
| Schedules / office hours | `admin.schedules.calendar`, `admin.schedules.office-hours.update` | `Admin\ScheduleCalendarController@index/saveOfficeHours` | `ScheduleCalendar`, `OfficeHoursSessions` | `Schedule`, `OfficeHour` | `admin/schedules/calendar`, `partials/office-hours` | `impact-confirm.js`, `stepper.js` |
| Same-day booking | `admin.schedules.same-day-booking.update` | `Admin\ScheduleCalendarController@saveSameDayBooking` | `ScheduleCalendarChanges` | `BarangaySetting` (+ `Support\SameDayBooking`) | `admin/schedules/partials/same-day-booking` | `same-day-booking.js` |
| Close day | `admin.schedules.closures.store`, `.impact` | `Admin\ScheduleCalendarController@storeClosure/closureImpact` | `ScheduleCalendarChanges`, `ClosedDayBookings` | `ScheduleClosure` | `admin/schedules/partials/closed-days`, `closed-day-impact` | `impact-confirm.js` |
| Book again | `resident.reservations.book-again` | `Resident\ReservationController@bookAgain` | `BookAgainDraft` | `Reservation` | `resident/reservations/wizard` | `resident-requests.js` |
| Print today | `admin.print-queue.index`, `.print`, `.ready` | `Admin\PrintQueueController@index/print/ready` | `PrintQueue`, `CertificatePrints` | `Reservation`, `ReservationDocument` | `admin/print-queue/index`, `row` | – |
| Certificate PDF generation | `admin.reservations.generated.store`, `admin.reservations.document.print-now` | `GeneratedReservationDocumentController@store`, `Admin\ReservationDocumentController@printNow` | `GeneratedReservationDocuments`, `FinalCertificatePdf`, `CanonicalDocumentPreview` | `ReservationDocument`, `DocumentTemplate` | `reservations/document-preview`, `admin/certificates/print` | `document-preview.js`, `certificate-canvas.js` |
| Certificate layout (setup) | `admin.services.document-layout.edit` | `Admin\DocumentLayoutController@edit/update` | `DocumentLayout`, `DocumentTemplateConfiguration` | `DocumentTemplate`, `DocumentField` | `admin/document-builder/designer` | `document-designer.js` |
| QR ticket (resident) | `resident.qr-tickets.index`, `.show`, `.image` | `Resident\QrTicketController` | `QrTicketIssuer`, `QrTicketRenderer` | `QrTicket` | `resident/qr-tickets/index`, `show` | `resident-requests.js` (print) |
| QR verification (admin) | `admin.qr-verification.index`, `.verify` | `Admin\QrVerificationController@index/verify` | `QrTicketVerifier`, `CheckInReservations` | `QrTicket`, `CheckinLog` | `admin/qr-verification/index` | `qr-verification.js` |
| Check-in | `admin.reservations.check-in.store` | `Admin\ReservationCheckInController@store` | `CheckInReservations` | `CheckinLog` | `admin/reservations/check-in` | – |
| IoT API (ESP32-CAM) | `iot.v1.status`, `iot.v1.scans`, `iot.v1.preview`, `iot.v1.pair` | `Api\IotScannerController` | `IotDeviceAuthentication`, `IotAutomaticScanner`, `IotDeviceControl` | `IotDevice`, `IotDeviceState` | – | – |
| IoT dashboard | `admin.iot-dashboard.index` | `Admin\IotDashboardController` | `IotMonitoring`, `IotDeviceControl` | `IotDevice` | `admin/iot/index` | `iot-dashboard.js`, `iot-scanner.js` |
| Messages | `admin.messages.index`, `resident.messages.index`, `*.messages.store` | `Admin\MessageController`, `Resident\MessageController` | `MessageThreads`, `MessageNotifications` | `MessageThread`, `Message` | `admin/messages/index`, `resident/messages/index`, `messages/thread` | `message-thread.js` |
| Notifications | `admin.notifications.index`, `resident.notifications.index`, `*.summary` | `NotificationController` | `NotificationStore`, `ReservationNotifications` | `DatabaseNotification` | `notifications/index`, `partials/notification-bell` | `notification-live.js`, `toast.js` |
| Emails | (queue, walang route) | – | `ResidentEmails` | – | `emails/branded`, `emails/branded-text` (`Mail\BrandedEmail`) | – |
| Reports (queries) | `admin.reports.reservations`, `.collections`, `.checkins`, `.documents`, `*.export` | `Admin\ReservationReportController`, `CollectionReportController`, `RecordedEventReportController`, `ReportExportController` | `ReportQueries` (dito ang queries), `ReservationReports`, `CollectionReports`, `RecordedEventReports`, `ReportCsvExports` | `Reservation`, `ReservationPayment`, `CheckinLog` | `admin/reports/*` | `report-print.js` |
| Activity log | `admin.activity-log.index`, `.export` | `Admin\ActivityLogController@index/export` | `ActivityFeed` (UNION query), `ActivityRecorder`, `ActivityLogCsv` | `AuditLog` | `admin/activity-log/index` | `activity-log.js` |
| Search | `admin.search.index`, `admin.search.suggest` | `Admin\SearchController@index/suggest` | `GlobalSearch` | `Reservation`, `User` | `admin/search/index` | `global-search.js` |
| Dashboards | `admin.home`, `resident.home` | `DashboardController@admin/resident` | `AdminAttention`, `ResidentAttention`, `PaymentCollections` | `Reservation` | `dashboards/admin`, `dashboards/resident` | `app-shell.js`, `attention-popup.js` |

## Scheduled tasks (`routes/console.php`)

Kailangan ng cron na tumatakbo bawat minuto (`php artisan schedule:run`).

| Oras (Manila) | Command | Ginagawa |
|---|---|---|
| 00:30 | `smartbarangay:sync-office-hours` | Ginagawa ang sessions ayon sa office hours. |
| 02:00 | `smartbarangay:cleanup-unverified-users --execute` | Binubura ang hindi na-verify na accounts. |
| 02:20 | `smartbarangay:cleanup-document-previews` | Binubura ang lumang preview PDFs. |
| 07:00 | `smartbarangay:admin-daily-summary` | Daily summary para kay admin. |
| 18:00 | `smartbarangay:resident-reminders` | Reminders para bukas at sa hindi pa nakukuhang documents. |
| bawat minuto | `queue:work database --queue=emails --stop-when-empty` | Nagpapadala ng emails na naka-queue. |
