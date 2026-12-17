<?php

namespace Tests\Support;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\DocumentTemplateConfiguration;
use App\Services\QrTicketIssuer;
use App\Services\ReservationDocumentInformation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/** Test fixture: an admin, and residents with bookings whose certificate can really be rendered. Now is Thursday, December 10, 2026, 10:00 AM. */
trait PrintableRequests
{
    private User $admin;

    protected function setUpPrintableRequests(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array', 'scheduling.max_days_ahead' => 60]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        Storage::fake('local');
        Mail::fake();
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
    }

    protected function tearDownPrintableRequests(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
    }

    /** @param  array<string, string>  $extra  more certificate fields, name => label */
    private function service(string $name = 'Barangay Clearance', string $fee = '0.00', array $extra = []): Service
    {
        $service = Service::create(['name' => $name, 'fee_amount' => $fee, 'is_active' => true]);
        $bytes = CertificatePdf::twoPages();
        $path = 'service-document-templates/'.$service->id.'/'.str_repeat('a', 40).'.pdf';
        Storage::disk('local')->put($path, $bytes);
        $master = $service->documentTemplate()->create(['original_filename' => 'A.pdf', 'stored_path' => $path,
            'mime_type' => 'application/pdf', 'file_size' => strlen($bytes), 'uploaded_at' => now()]);
        app(DocumentTemplateConfiguration::class)->create($service, ['pdf_id' => $master->id, 'pdf_revision' => $master->revision(), 'is_active' => true], $this->admin->id);
        $template = $service->dynamicDocumentTemplate()->first();
        $y = 90;
        foreach (['resident_name' => 'Resident Name'] + $extra as $field => $label) {
            $template->fields()->create(['field_name' => $field, 'source' => $field === 'resident_name' ? 'system' : 'custom', 'label' => $label,
                'field_type' => 'text', 'is_required' => $field === 'resident_name'])
                ->positions()->create(['page_number' => 1, 'x_position' => 40, 'y_position' => $y += 40, 'width' => 230, 'height' => 30,
                    'font_size' => 12, 'alignment' => 'left', 'text_behavior' => 'wrap']);
        }

        return $service;
    }

    private function resident(string $name = 'Maria Santos'): User
    {
        return User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, 'name' => $name]);
    }

    private function slot(string $date, string $start = '14:00:00', string $end = '15:00:00'): Schedule
    {
        return Schedule::whereDate('date', $date)->where('start_time', $start)->first()
            ?? Schedule::create(['date' => $date, 'start_time' => $start, 'end_time' => $end, 'capacity' => 10, 'is_active' => true]);
    }

    /** A booking made two days ago, so the resident is asked whether they will come. */
    private function booking(Service $service, string $status = 'ready_for_pickup', string $date = '2026-12-10', ?User $owner = null, ?CarbonImmutable $bookedAt = null): Reservation
    {
        $owner ??= $this->resident();
        $slot = $this->slot($date);
        $bookedAt ??= CarbonImmutable::now('UTC')->subDays(2);
        $reservation = $owner->reservations()->make(['service_id' => $service->id, 'schedule_id' => $slot->id, 'status' => $status]);
        $reservation->forceFill(['fee_snapshot' => $service->fee_amount, 'created_at' => $bookedAt, 'appointment_date' => $date,
            'appointment_start_time' => $slot->start_time, 'appointment_end_time' => $slot->end_time,
            'resident_snapshot' => ['resident_name' => $owner->name, 'resident_contact' => null]])->save();
        app(ReservationDocumentInformation::class)->store($reservation, $service->dynamicDocumentTemplate()->first()->load('fields'), [],
            app(ReservationDocumentInformation::class)->profile($owner));
        app(QrTicketIssuer::class)->issue($reservation);
        if ($status === 'ready_for_pickup') {
            $reservation->statusHistories()->create(['from_status' => ReservationStatus::Approved, 'to_status' => ReservationStatus::ReadyForPickup,
                'changed_by' => $this->admin->id, 'changed_at' => $bookedAt->addHour()]);
        }

        return $reservation->fresh();
    }

    /** A fresh session, so moving the clock never ends in the inactivity sign-out. */
    private function signedIn(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    private function printNow(Reservation $reservation)
    {
        return $this->signedIn($this->admin)->post(route('admin.reservations.document.print-now', $reservation));
    }

    private function checkIn(Reservation $reservation): void
    {
        $this->signedIn($this->admin)->postJson('/admin/qr-verification', ['payload' => $reservation->qrTicket->encodedPayload()])->assertJsonPath('valid', true);
        $this->post(route('admin.reservations.check-in.store', $reservation), ['confirm_checkin' => 1])->assertSessionHasNoErrors();
    }

    private function pay(Reservation $reservation)
    {
        return $this->signedIn($this->admin)->post(route('admin.reservations.payment.store', $reservation), ['confirm_payment' => 1]);
    }

    private function complete(Reservation $reservation)
    {
        return $this->signedIn($this->admin)->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'ready_for_pickup', 'status' => 'completed']);
    }

    private function markMissed(Reservation $reservation)
    {
        return $this->signedIn($this->admin)->post(route('admin.reservations.mark-missed.store', $reservation), ['expected_status' => 'ready_for_pickup', 'confirm_mark_missed' => '1']);
    }

    private function reopen(Reservation $reservation, string $reason = 'The resident called and will come late.')
    {
        return $this->signedIn($this->admin)->post(route('admin.reservations.reopen.store', $reservation), ['reopen_reason' => $reason]);
    }
}
