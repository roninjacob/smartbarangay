<?php

// Lahat ng web routes: public pages, auth, resident at admin.
use App\Enums\UserRole;
use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\BarangayOfficialsController;
use App\Http\Controllers\Admin\CertificatePrintController;
use App\Http\Controllers\Admin\CollectionReportController;
use App\Http\Controllers\Admin\DetailCorrectionController;
use App\Http\Controllers\Admin\DocumentFieldController;
use App\Http\Controllers\Admin\DocumentLayoutController;
use App\Http\Controllers\Admin\DocumentTemplateController;
use App\Http\Controllers\Admin\IotDashboardController;
use App\Http\Controllers\Admin\IotScannerController;
use App\Http\Controllers\Admin\MessageController as AdminMessageController;
use App\Http\Controllers\Admin\PayFirstController;
use App\Http\Controllers\Admin\PrintQueueController;
use App\Http\Controllers\Admin\QrVerificationController;
use App\Http\Controllers\Admin\RecordedEventReportController;
use App\Http\Controllers\Admin\ReportExportController;
use App\Http\Controllers\Admin\ReservationCheckInController;
use App\Http\Controllers\Admin\ReservationController as AdminReservationController;
use App\Http\Controllers\Admin\ReservationDocumentController;
use App\Http\Controllers\Admin\ReservationPaymentController;
use App\Http\Controllers\Admin\ReservationReportController;
use App\Http\Controllers\Admin\ScheduleCalendarController;
use App\Http\Controllers\Admin\SearchController;
use App\Http\Controllers\Admin\ServiceCertificateController;
use App\Http\Controllers\Admin\ServiceController;
use App\Http\Controllers\Admin\ServiceDocumentTemplateController;
use App\Http\Controllers\Admin\ServiceRequirementController;
use App\Http\Controllers\Admin\SitioController;
use App\Http\Controllers\Admin\UserController as AdminUserController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\Auth\SessionActivityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GeneratedReservationDocumentController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PrivacyNoticeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReservationAttachmentController;
use App\Http\Controllers\ReservationDocumentPreviewController;
use App\Http\Controllers\ReservationFollowupController;
use App\Http\Controllers\Resident\EmailPreferencesController;
use App\Http\Controllers\Resident\MessageController;
use App\Http\Controllers\Resident\PickupPlanController;
use App\Http\Controllers\Resident\QrTicketController;
use App\Http\Controllers\Resident\RequestCorrectionController;
use App\Http\Controllers\Resident\RequestStatusController;
use App\Http\Controllers\Resident\ReservationCancellationController;
use App\Http\Controllers\Resident\ReservationController;
use App\Http\Controllers\Resident\ReservationViewController;
use App\Http\Controllers\Resident\ResidencyReviewController;
use App\Http\Controllers\UserPreferencesController;
use App\Http\Middleware\EnsureResidencyApproved;
use Illuminate\Support\Facades\Route;

Route::get('/', HomeController::class)->name('home');
Route::get('/privacy', PrivacyNoticeController::class)->name('privacy');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])
        ->middleware('throttle:6,1')->name('register.store');
});

// A reset link may open in a browser with an active session. The broker checks the token and email.
Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
Route::post('/forgot-password', [PasswordResetController::class, 'send'])
    ->middleware('throttle:password-email')->name('password.email');
Route::get('/reset-password/{token}', [PasswordResetController::class, 'reset'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'update'])
    ->middleware('throttle:6,1')->name('password.update');

Route::middleware('auth')->group(function () {
    foreach (UserRole::cases() as $role) {
        Route::prefix($role->value.'/notifications')->name($role->value.'.notifications.')
            ->middleware(['role:'.$role->value, 'verified'])->group(function () {
                Route::get('/', [NotificationController::class, 'index'])->name('index');
                Route::get('/summary', [NotificationController::class, 'summary'])->middleware('throttle:60,1')->name('summary');
                Route::post('/read-all', [NotificationController::class, 'readAll'])->name('read-all');
                Route::post('/{notification}/open', [NotificationController::class, 'open'])->whereUuid('notification')->name('open');
                Route::post('/{notification}/read', [NotificationController::class, 'read'])->whereUuid('notification')->name('read');
            });
    }
    Route::post('/resident/notifications/acknowledge', [NotificationController::class, 'acknowledge'])
        ->middleware(['role:'.UserRole::Resident->value, 'verified'])->name('resident.notifications.acknowledge');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->block(10, 10)->name('logout');
    Route::get('/session/activity', SessionActivityController::class)->middleware('throttle:session-activity')->name('session.activity');
    Route::post('/session/activity', SessionActivityController::class)->middleware('throttle:session-activity')->name('session.activity.extend');
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verification-status', [EmailVerificationController::class, 'status'])
        ->middleware('throttle:verification-status')->name('verification.status');
    Route::get('/email/change', [EmailVerificationController::class, 'editEmail'])->name('verification.email.edit');
    Route::put('/email/change', [EmailVerificationController::class, 'updateEmail'])
        ->middleware('throttle:verification-email')->name('verification.email.update');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
        ->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])
        ->middleware('throttle:verification-email')->name('verification.send');
    Route::get('/resident/home', [DashboardController::class, 'resident'])
        ->middleware(['role:'.UserRole::Resident->value, 'verified'])->name('resident.home');
    Route::get('/admin/home', [DashboardController::class, 'admin'])
        ->middleware(['role:'.UserRole::Admin->value, 'verified'])->name('admin.home');
    Route::prefix('resident/settings')->name('resident.settings.')
        ->middleware(['role:'.UserRole::Resident->value, 'verified'])->group(function () {
            Route::get('/', [UserPreferencesController::class, 'edit'])->name('edit');
            Route::put('/', [UserPreferencesController::class, 'update'])->name('update');
        });
    Route::prefix('resident/profile')->name('resident.profile.')
        ->middleware(['role:'.UserRole::Resident->value, 'verified'])->group(function () {
            Route::put('/demographics', [ProfileController::class, 'updateDemographics'])->block(10, 10)->name('demographics.update');
            Route::get('/', [ProfileController::class, 'edit'])->name('edit');
            Route::put('/', [ProfileController::class, 'update'])->block(10, 10)->name('update');
            Route::put('/password', [PasswordController::class, 'update'])->middleware('throttle:password-change')->name('password.update');
            Route::put('/email-preferences', [EmailPreferencesController::class, 'update'])->name('email-preferences.update');
            Route::get('/picture', [ProfileController::class, 'picture'])->name('picture');
            Route::post('/picture', [ProfileController::class, 'updatePicture'])->block(10, 10)->name('picture.update');
            Route::delete('/picture', [ProfileController::class, 'destroyPicture'])->block(10, 10)->name('picture.destroy');
        });
    Route::get('/resident/messages', [MessageController::class, 'index'])
        ->middleware(['role:'.UserRole::Resident->value, 'verified'])->name('resident.messages.index');
    Route::prefix('resident/residency')->name('resident.residency.')
        ->middleware(['role:'.UserRole::Resident->value, 'verified'])->group(function () {
            Route::post('/review', [ResidencyReviewController::class, 'store'])->middleware('throttle:6,1')->block(10, 10)->name('review.store');
            Route::get('/messages', [MessageController::class, 'residency'])->middleware('throttle:message-updates')->name('messages.poll');
            Route::post('/messages', [MessageController::class, 'storeForResidency'])->middleware('throttle:message-send')->block(10, 10)->name('messages.store');
        });
    Route::prefix('resident/reservations')->name('resident.reservations.')
        ->middleware(['role:'.UserRole::Resident->value, 'verified'])->group(function () {
            Route::get('/{reservation}/attachments/{attachment}', [ReservationAttachmentController::class, 'resident'])
                ->whereNumber(['reservation', 'attachment'])->name('attachments.download');
            Route::get('/', [ReservationViewController::class, 'index'])->name('index');
            // Nabubuksan din galing sa email, kaya sinasabihan sa lumang request ang resident na hindi pa
            // makakapag-book kung bakit, imbes na 403 page.
            Route::get('/{reservation}/book-again', [ReservationController::class, 'bookAgain'])->whereNumber('reservation')->block(10, 10)->name('book-again');
            Route::middleware(EnsureResidencyApproved::class)->group(function () {
                Route::get('/create', [ReservationController::class, 'create'])->block(10, 10)->name('create');
                Route::post('/service', [ReservationController::class, 'selectService'])->block(10, 10)->name('service');
                Route::get('/requirements', [ReservationController::class, 'requirements'])->block(10, 10)->name('requirements');
                Route::post('/requirements', [ReservationController::class, 'reviewRequirements'])->block(10, 10)->name('requirements.review');
                Route::get('/schedule', [ReservationController::class, 'schedule'])->block(10, 10)->name('schedule');
                Route::post('/schedule', [ReservationController::class, 'selectSchedule'])->block(10, 10)->name('schedule.select');
                Route::get('/confirm', [ReservationController::class, 'confirm'])->block(10, 10)->name('confirm');
                Route::post('/', [ReservationController::class, 'store'])->block(10, 10)->name('store');
            });
            Route::get('/{reservation}/generated-document', [GeneratedReservationDocumentController::class, 'show'])->whereNumber('reservation')->name('generated.show');
            Route::get('/{reservation}/generated-document/pdf', [GeneratedReservationDocumentController::class, 'pdf'])->whereNumber('reservation')->name('generated.pdf');
            Route::get('/{reservation}/generated-document/download', [GeneratedReservationDocumentController::class, 'download'])->whereNumber('reservation')->name('generated.download');
            Route::get('/{reservation}/document-preview', [ReservationDocumentPreviewController::class, 'show'])->whereNumber('reservation')->name('document-preview.show');
            Route::get('/{reservation}/document-preview/pdf', [ReservationDocumentPreviewController::class, 'pdf'])->whereNumber('reservation')->name('document-preview.pdf');
            Route::get('/{reservation}', [ReservationViewController::class, 'show'])->whereNumber('reservation')->name('show');
            Route::get('/{reservation}/messages', [MessageController::class, 'reservation'])->whereNumber('reservation')->middleware('throttle:message-updates')->name('messages.poll');
            Route::post('/{reservation}/messages', [MessageController::class, 'storeForReservation'])->whereNumber('reservation')->middleware('throttle:message-send')->block(10, 10)->name('messages.store');
            Route::post('/{reservation}/cancel', ReservationCancellationController::class)->whereNumber('reservation')->block(10, 10)->name('cancel');
            Route::post('/{reservation}/pickup-answer', [PickupPlanController::class, 'answer'])->whereNumber('reservation')->middleware('throttle:10,1')->block(10, 10)->name('pickup.answer');
            Route::post('/{reservation}/pickup-day', [PickupPlanController::class, 'chooseDay'])->whereNumber('reservation')->middleware('throttle:10,1')->block(10, 10)->name('pickup.day');
            Route::post('/{reservation}/cancellation-requests', [ReservationFollowupController::class, 'requestCancellation'])->whereNumber('reservation')->middleware('throttle:6,1')->block(10, 10)->name('cancellation-requests.store');
            Route::post('/{reservation}/cancellation-requests/withdraw', [ReservationFollowupController::class, 'withdrawCancellation'])->whereNumber('reservation')->middleware('throttle:6,1')->block(10, 10)->name('cancellation-requests.withdraw');
            Route::get('/{reservation}/edit', [RequestCorrectionController::class, 'edit'])->whereNumber('reservation')->block(10, 10)->name('edit');
            Route::put('/{reservation}', [RequestCorrectionController::class, 'update'])->whereNumber('reservation')->middleware('throttle:10,1')->block(10, 10)->name('update');
        });
    Route::prefix('resident/qr-tickets')->name('resident.qr-tickets.')
        ->middleware(['role:'.UserRole::Resident->value, 'verified'])->group(function () {
            Route::get('/', [QrTicketController::class, 'index'])->name('index');
            Route::get('/{qrTicket}', [QrTicketController::class, 'show'])->whereNumber('qrTicket')->name('show');
            Route::get('/{qrTicket}/image', [QrTicketController::class, 'image'])->whereNumber('qrTicket')->name('image');
        });
    Route::prefix('resident/request-status')->name('resident.request-status.')
        ->middleware(['role:'.UserRole::Resident->value, 'verified'])->group(function () {
            Route::get('/', [RequestStatusController::class, 'index'])->name('index');
            Route::get('/{reservation}', [RequestStatusController::class, 'show'])->whereNumber('reservation')->name('show');
        });
    Route::prefix('admin')->name('admin.')->middleware(['role:'.UserRole::Admin->value, 'verified'])->group(function () {
        Route::get('/settings', [UserPreferencesController::class, 'edit'])->name('settings.edit');
        Route::put('/settings', [UserPreferencesController::class, 'update'])->name('settings.update');
        Route::put('/settings/officials', [BarangayOfficialsController::class, 'update'])->name('settings.officials.update');
        Route::get('/reports/reservations/export', [ReportExportController::class, 'reservations'])->name('reports.reservations.export');
        Route::get('/reports/collections/export', [ReportExportController::class, 'collections'])->name('reports.collections.export');
        Route::get('/reports/checkins/export', [ReportExportController::class, 'checkins'])->name('reports.checkins.export');
        Route::get('/reports/documents/export', [ReportExportController::class, 'documents'])->name('reports.documents.export');
        Route::get('/reports/reservations', ReservationReportController::class)->name('reports.reservations');
        Route::get('/reports/collections', CollectionReportController::class)->name('reports.collections');
        Route::get('/reports/checkins', [RecordedEventReportController::class, 'checkins'])->name('reports.checkins');
        Route::get('/reports/documents', [RecordedEventReportController::class, 'documents'])->name('reports.documents');
        Route::get('/iot-dashboard', [IotDashboardController::class, 'index'])->name('iot-dashboard.index');
        Route::get('/iot-dashboard/data', [IotDashboardController::class, 'data'])->middleware('throttle:30,1')->name('iot-dashboard.data');
        // Software control ng scanner: ON/OFF at restart.
        Route::post('/iot-dashboard/devices/{device}/scanner', [IotDashboardController::class, 'scanner'])
            ->whereUuid('device')->middleware('throttle:20,1')->name('iot-dashboard.scanner');
        Route::post('/iot-dashboard/devices/{device}/restart', [IotDashboardController::class, 'restart'])
            ->whereUuid('device')->middleware('throttle:3,1')->name('iot-dashboard.restart');
        Route::get('/qr-verification', [QrVerificationController::class, 'index'])->name('qr-verification.index');
        Route::prefix('iot-scanner')->name('iot-scanner.')->middleware('throttle:240,1')->group(function () {
            Route::post('/connect', [IotScannerController::class, 'connect'])->block()->name('connect');
            Route::post('/preview', [IotScannerController::class, 'preview'])->block()->name('preview');
            Route::get('/frame', [IotScannerController::class, 'frame'])->block()->name('frame');
            Route::get('/devices', [IotScannerController::class, 'devices'])->name('devices');
            Route::post('/challenge', [IotScannerController::class, 'challenge'])->block(10, 10)->name('challenge');
            Route::post('/poll', [IotScannerController::class, 'poll'])->block(10, 10)->name('poll');
            Route::post('/disconnect', [IotScannerController::class, 'disconnect'])->block(10, 10)->name('disconnect');
        });
        Route::post('/qr-verification', [QrVerificationController::class, 'verify'])->middleware('throttle:30,1')->name('qr-verification.verify');
        Route::get('/reservations/{reservation}/attachments/{attachment}', [ReservationAttachmentController::class, 'admin'])
            ->whereNumber(['reservation', 'attachment'])->name('reservations.attachments.download');
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/profile', [ProfileController::class, 'update'])->block(10, 10)->name('profile.update');
        Route::put('/profile/password', [PasswordController::class, 'update'])->middleware('throttle:password-change')->name('profile.password.update');
        Route::get('/profile/picture', [ProfileController::class, 'picture'])->name('profile.picture');
        Route::post('/profile/picture', [ProfileController::class, 'updatePicture'])->block(10, 10)->name('profile.picture.update');
        Route::delete('/profile/picture', [ProfileController::class, 'destroyPicture'])->block(10, 10)->name('profile.picture.destroy');
        Route::get('/users/{user}/picture', [ProfileController::class, 'residentPicture'])->whereNumber('user')->name('users.picture');
        Route::get('/sitios', [SitioController::class, 'index'])->name('sitios.index');
        Route::post('/sitios', [SitioController::class, 'store'])->middleware('throttle:30,1')->name('sitios.store');
        Route::patch('/sitios/{sitio}', [SitioController::class, 'update'])->whereNumber('sitio')->middleware('throttle:30,1')->name('sitios.update');
        Route::patch('/sitios/{sitio}/status', [SitioController::class, 'updateStatus'])->whereNumber('sitio')->middleware('throttle:30,1')->name('sitios.status');
        Route::delete('/sitios/{sitio}', [SitioController::class, 'destroy'])->whereNumber('sitio')->middleware('throttle:30,1')->name('sitios.destroy');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->whereNumber('user')->name('users.show');
        Route::patch('/users/{user}/status', [AdminUserController::class, 'updateStatus'])->whereNumber('user')->name('users.status');
        Route::patch('/users/{user}/pay-first', [PayFirstController::class, 'update'])->whereNumber('user')->middleware('throttle:30,1')->name('users.pay-first');
        Route::patch('/users/{user}/residency', [AdminUserController::class, 'reviewResidency'])
            ->whereNumber('user')->middleware('throttle:residency-review')->name('users.residency');
        Route::get('/users/{user}/messages', [AdminMessageController::class, 'residency'])->whereNumber('user')->middleware('throttle:message-updates')->name('users.messages.poll');
        Route::post('/users/{user}/messages', [AdminMessageController::class, 'storeForResidency'])->whereNumber('user')->middleware('throttle:message-send')->name('users.messages.store');
        Route::get('/messages', [AdminMessageController::class, 'index'])->name('messages.index');
        Route::post('/messages/{thread}/handled', [AdminMessageController::class, 'handled'])->whereNumber('thread')->name('messages.handled');
        Route::get('/reservations/{reservation}/messages', [AdminMessageController::class, 'reservation'])->whereNumber('reservation')->middleware('throttle:message-updates')->name('reservations.messages.poll');
        Route::post('/reservations/{reservation}/messages', [AdminMessageController::class, 'storeForReservation'])->whereNumber('reservation')->middleware('throttle:message-send')->name('reservations.messages.store');
        Route::get('/reservations', [AdminReservationController::class, 'index'])->name('reservations.index');
        Route::get('/activity-log', [ActivityLogController::class, 'index'])->name('activity-log.index');
        Route::get('/activity-log/export', [ActivityLogController::class, 'export'])->middleware('throttle:10,1')->name('activity-log.export');
        Route::get('/search', [SearchController::class, 'index'])->middleware('throttle:60,1')->name('search.index');
        Route::get('/search/suggest', [SearchController::class, 'suggest'])->middleware('throttle:search-suggest')->name('search.suggest');
        Route::post('/reservations/{reservation}/payment', [ReservationPaymentController::class, 'store'])->whereNumber('reservation')->name('reservations.payment.store');
        Route::post('/reservations/{reservation}/check-in', [ReservationCheckInController::class, 'store'])->whereNumber('reservation')->name('reservations.check-in.store');
        Route::post('/reservations/{reservation}/cancellation-requests/{cancellation}/review', [ReservationFollowupController::class, 'reviewCancellation'])->whereNumber(['reservation', 'cancellation'])->middleware('throttle:10,1')->name('reservations.cancellation-requests.review');
        Route::post('/reservations/{reservation}/missed-appointment', [ReservationFollowupController::class, 'missed'])->whereNumber('reservation')->middleware('throttle:10,1')->name('reservations.missed.store');
        Route::post('/reservations/{reservation}/mark-missed', [ReservationFollowupController::class, 'markMissed'])->whereNumber('reservation')->middleware('throttle:10,1')->name('reservations.mark-missed.store');
        Route::post('/reservations/{reservation}/office-cancel', [ReservationFollowupController::class, 'officeCancel'])->whereNumber('reservation')->middleware('throttle:10,1')->name('reservations.office-cancel.store');
        Route::post('/reservations/{reservation}/close-without-release', [ReservationFollowupController::class, 'closeWithoutRelease'])->whereNumber('reservation')->middleware('throttle:10,1')->name('reservations.close-without-release.store');
        Route::get('/reservations/{reservation}/certificate/print', [ReservationDocumentController::class, 'print'])->whereNumber('reservation')->name('reservations.document.print');
        Route::post('/reservations/{reservation}/certificate/print', [ReservationDocumentController::class, 'printNow'])->whereNumber('reservation')->middleware('throttle:30,1')->name('reservations.document.print-now');
        Route::post('/reservations/{reservation}/reopen', [ReservationFollowupController::class, 'reopen'])->whereNumber('reservation')->middleware('throttle:10,1')->name('reservations.reopen.store');
        Route::post('/reservations/{reservation}/return', [ReservationFollowupController::class, 'returnForCorrection'])->whereNumber('reservation')->middleware('throttle:10,1')->name('reservations.return.store');
        Route::post('/reservations/{reservation}/pickup-day', [ReservationFollowupController::class, 'setPickupDay'])->whereNumber('reservation')->middleware('throttle:10,1')->name('reservations.pickup-day.store');
        Route::post('/reservations/{reservation}/payment/void', [ReservationPaymentController::class, 'void'])->whereNumber('reservation')->middleware('throttle:10,1')->name('reservations.payment.void');
        Route::get('/reservations/{reservation}/details/edit', [DetailCorrectionController::class, 'edit'])->whereNumber('reservation')->name('reservations.details.edit');
        Route::put('/reservations/{reservation}/details', [DetailCorrectionController::class, 'update'])->whereNumber('reservation')->middleware('throttle:10,1')->name('reservations.details.update');
        Route::post('/reservations/{reservation}/certificate/replace', [DetailCorrectionController::class, 'reprint'])->whereNumber('reservation')->middleware('throttle:10,1')->name('reservations.certificate.replace');
        Route::get('/print-queue', [PrintQueueController::class, 'index'])->name('print-queue.index');
        Route::post('/print-queue/print', [PrintQueueController::class, 'print'])->middleware('throttle:10,1')->name('print-queue.print');
        Route::post('/print-queue/ready', [PrintQueueController::class, 'ready'])->middleware('throttle:10,1')->name('print-queue.ready');
        Route::get('/certificates/print/{token}', [CertificatePrintController::class, 'show'])->where('token', '[A-Za-z0-9]{40}')->name('certificates.print.show');
        Route::get('/certificates/print/{token}/pdf', [CertificatePrintController::class, 'pdf'])->where('token', '[A-Za-z0-9]{40}')->name('certificates.print.pdf');
        Route::post('/reservations/{reservation}/generated-document', [GeneratedReservationDocumentController::class, 'store'])->whereNumber('reservation')->middleware('throttle:6,1')->name('reservations.generated.store');
        Route::get('/reservations/{reservation}/generated-document', [GeneratedReservationDocumentController::class, 'show'])->whereNumber('reservation')->name('reservations.generated.show');
        Route::get('/reservations/{reservation}/generated-document/pdf', [GeneratedReservationDocumentController::class, 'pdf'])->whereNumber('reservation')->name('reservations.generated.pdf');
        Route::get('/reservations/{reservation}/generated-document/download', [GeneratedReservationDocumentController::class, 'download'])->whereNumber('reservation')->name('reservations.generated.download');
        Route::get('/reservations/{reservation}/document-preview', [ReservationDocumentPreviewController::class, 'show'])->whereNumber('reservation')->name('reservations.document-preview.show');
        Route::get('/reservations/{reservation}/document-preview/pdf', [ReservationDocumentPreviewController::class, 'pdf'])->whereNumber('reservation')->name('reservations.document-preview.pdf');
        Route::get('/reservations/{reservation}', [AdminReservationController::class, 'show'])->whereNumber('reservation')->name('reservations.show');
        Route::patch('/reservations/{reservation}/status', [AdminReservationController::class, 'updateStatus'])->whereNumber('reservation')->name('reservations.status');
        Route::get('/schedules/calendar', [ScheduleCalendarController::class, 'index'])->name('schedules.calendar');
        Route::put('/schedules/office-hours', [ScheduleCalendarController::class, 'saveOfficeHours'])->name('schedules.office-hours.update');
        Route::put('/schedules/office-hours/impact', [ScheduleCalendarController::class, 'officeHoursImpact'])->name('schedules.office-hours.impact');
        Route::put('/schedules/same-day-booking', [ScheduleCalendarController::class, 'saveSameDayBooking'])->name('schedules.same-day-booking.update');
        Route::patch('/schedules/days/{date}/capacity', [ScheduleCalendarController::class, 'updateDayCapacity'])->where('date', '\d{4}-\d{2}-\d{2}')->name('schedules.days.capacity');
        Route::post('/schedules/days/{date}/sessions', [ScheduleCalendarController::class, 'openDay'])->where('date', '\d{4}-\d{2}-\d{2}')->name('schedules.days.sessions');
        Route::post('/schedules/closures', [ScheduleCalendarController::class, 'storeClosure'])->name('schedules.closures.store');
        Route::post('/schedules/closures/impact', [ScheduleCalendarController::class, 'closureImpact'])->name('schedules.closures.impact');
        Route::delete('/schedules/closures/{closure}', [ScheduleCalendarController::class, 'destroyClosure'])->whereNumber('closure')->name('schedules.closures.destroy');
        Route::post('/schedules/open-days', [ScheduleCalendarController::class, 'storeOpenDay'])->name('schedules.open-days.store');
        Route::delete('/schedules/open-days/{openDay}', [ScheduleCalendarController::class, 'destroyOpenDay'])->whereNumber('openDay')->name('schedules.open-days.destroy');
        Route::delete('/schedules/open-days/{openDay}/impact', [ScheduleCalendarController::class, 'openDayImpact'])->whereNumber('openDay')->name('schedules.open-days.impact');
        Route::patch('/schedules/{schedule}/status', [ScheduleCalendarController::class, 'updateStatus'])->whereNumber('schedule')->name('schedules.status');
        Route::patch('/services/{service}/status', [ServiceController::class, 'updateStatus'])->name('services.status');
        Route::get('/services/{service}/document-layout', [DocumentLayoutController::class, 'edit'])->whereNumber('service')->name('services.document-layout.edit');
        Route::put('/services/{service}/document-layout', [DocumentLayoutController::class, 'update'])->whereNumber('service')->name('services.document-layout.update');
        Route::get('/services/{service}/document-layout/pdf', [DocumentLayoutController::class, 'pdf'])->whereNumber('service')->name('services.document-layout.pdf');
        Route::get('/services/{service}/document-configuration', [DocumentTemplateController::class, 'index'])->whereNumber('service')->name('services.document-configuration.index');
        Route::post('/services/{service}/document-configuration', [DocumentTemplateController::class, 'store'])->whereNumber('service')->name('services.document-configuration.store');
        Route::patch('/services/{service}/document-configuration', [DocumentTemplateController::class, 'update'])->whereNumber('service')->name('services.document-configuration.update');
        Route::get('/services/{service}/document-fields/create', [DocumentFieldController::class, 'create'])->whereNumber('service')->name('services.document-fields.create');
        Route::post('/services/{service}/document-fields', [DocumentFieldController::class, 'store'])->whereNumber('service')->name('services.document-fields.store');
        Route::get('/services/{service}/document-fields/{documentField}/edit', [DocumentFieldController::class, 'edit'])->whereNumber(['service', 'documentField'])->name('services.document-fields.edit');
        Route::put('/services/{service}/document-fields/{documentField}', [DocumentFieldController::class, 'update'])->whereNumber(['service', 'documentField'])->name('services.document-fields.update');
        Route::delete('/services/{service}/document-fields/{documentField}', [DocumentFieldController::class, 'destroy'])->whereNumber(['service', 'documentField'])->name('services.document-fields.destroy');
        Route::get('/services/{service}/certificates', [ServiceCertificateController::class, 'index'])->whereNumber('service')->name('services.certificates.index');
        Route::get('/services/{service}/template/preview', [ServiceDocumentTemplateController::class, 'preview'])->whereNumber('service')->name('services.template.preview');
        Route::get('/services/{service}/template/print', [ServiceDocumentTemplateController::class, 'print'])->whereNumber('service')->name('services.template.print');
        Route::get('/services/{service}/template', [ServiceDocumentTemplateController::class, 'download'])->whereNumber('service')->name('services.template.download');
        Route::delete('/services/{service}/template', [ServiceDocumentTemplateController::class, 'destroy'])->whereNumber('service')->name('services.template.destroy');
        Route::resource('services', ServiceController::class)->only(['index', 'create', 'store', 'edit', 'update']);
        Route::resource('services.requirements', ServiceRequirementController::class)
            ->parameters(['requirements' => 'serviceRequirement'])->scoped()
            ->only(['index', 'create', 'store', 'edit', 'update', 'destroy']);
    });
});
