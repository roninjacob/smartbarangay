<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\AccountNotifications;
use App\Services\QrTicketIssuer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccountsNoticesTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo(CarbonImmutable::parse('2026-11-20 09:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'name' => 'Active Admin']);
    }

    /** Switch users with a fresh session (the session password hash belongs to the previous user). */
    private function signIn(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    private function identity(array $changes = []): array
    {
        return array_replace(['first_name' => 'Maria', 'last_name' => 'Synthetic', 'birthdate' => '2000-01-01', 'contact_number' => '09171234567',
            'address_street' => 'Coastal Road'], $changes);
    }

    private function registerResident(): User
    {
        $this->post(route('register.store'), [...$this->identity(), 'email' => 'maria@example.test',
            'password' => 'Resident123!', 'password_confirmation' => 'Resident123!', 'privacy_consent' => '1'])
            ->assertSessionHasNoErrors()->assertRedirect(route('verification.notice'));
        auth()->logout();

        return User::where('email', 'maria@example.test')->sole();
    }

    private function verify(User $user)
    {
        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

        return $this->signIn($user)->get($url);
    }

    private function approvedResident(): User
    {
        $resident = $this->registerResident();
        $resident->forceFill(['email_verified_at' => now(), 'residency_status' => ResidencyStatus::Approved, 'residency_revision' => 1])->save();

        return $resident->fresh();
    }

    // 1. Admin: new resident waiting for review

    public function test_verifying_email_notifies_active_verified_admins_once(): void
    {
        $inactive = User::factory()->create(['role' => UserRole::Admin, 'is_active' => false]);
        $unverified = User::factory()->unverified()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $resident = $this->registerResident();
        $this->assertSame(0, $this->admin->notifications()->count(), 'registration alone does not notify');

        $this->verify($resident)->assertRedirect();
        $notice = $this->admin->notifications()->sole();
        $this->assertSame(AccountNotifications::ADMIN_RESIDENT_REVIEW, $notice->type);
        $this->assertSame('New Resident Account', $notice->data['title']);
        $this->assertSame('Maria Synthetic created an account and is waiting for residency review.', $notice->data['message']);
        $this->assertSame('account:new-resident:'.$resident->id.':'.$resident->fresh()->residency_revision, $notice->event_key);
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(0, $unverified->notifications()->count());
        $this->assertSame(0, $resident->notifications()->count());

        // Opening it leads to the resident's admin page.
        $this->signIn($this->admin)->post(route('admin.notifications.open', $notice->id))->assertRedirect(route('admin.users.show', $resident));

        // A repeated verification link does not notify again.
        $this->verify($resident->fresh())->assertRedirect();
        $this->assertSame(1, $this->admin->notifications()->count());
    }

    public function test_admin_email_verification_does_not_notify(): void
    {
        $newAdmin = User::factory()->unverified()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $this->verify($newAdmin)->assertRedirect();
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    // 2. Resident: residency decision

    public static function decisions(): array
    {
        return [
            'approved' => ['approved', null, 'Your Barangay Calayo residency is approved. You can now submit document requests.'],
            'needs correction' => ['needs_correction', 'Please fix your street.', 'The barangay office asked you to correct your profile. Open your profile, correct it, then choose "Submit for review".'],
            'rejected' => ['rejected', 'Not in our records.', 'Your residency in Barangay Calayo was not approved. Open your profile to see the message from the office.'],
        ];
    }

    #[DataProvider('decisions')]
    public function test_residency_decision_notifies_the_resident(string $status, ?string $message, string $text): void
    {
        $resident = $this->registerResident();
        $resident->forceFill(['email_verified_at' => now()])->save();
        $this->withSession(['password_hash_web' => $this->admin->password])->actingAs($this->admin)
            ->patch(route('admin.users.residency', $resident), ['residency_status' => $status,
                'expected_residency_revision' => $resident->fresh()->residency_revision, 'resident_message' => $message])
            ->assertSessionHasNoErrors();
        $notice = $resident->notifications()->sole();
        $this->assertSame(AccountNotifications::RESIDENT_RESIDENCY_DECISION, $notice->type);
        $this->assertSame($text, $notice->data['message']);
        $this->assertSame('account:residency-review:'.$resident->residencyReviews()->sole()->id, $notice->event_key);
        $this->assertSame(0, $this->admin->notifications()->count());

        $this->signIn($resident->fresh())->post(route('resident.notifications.open', $notice->id))->assertRedirect(route('resident.profile.edit'));
    }

    // 3. Profile edits that reset residency

    public function test_identity_edit_by_an_approved_resident_resets_and_notifies_both_sides(): void
    {
        $resident = $this->approvedResident();
        $this->signIn($resident)->get(route('resident.profile.edit'))->assertOk()
            ->assertSee('Changing your name, birthdate or address sends your residency back for review. You cannot submit new requests until the office approves it again.');

        $this->put(route('resident.profile.update'), $this->identity(['last_name' => 'Changed']))->assertSessionHasNoErrors();
        $resident->refresh();
        $this->assertSame(ResidencyStatus::Pending, $resident->residency_status);
        $this->assertSame('You changed your profile, so your residency is back in review. You can still track your existing requests.',
            $resident->notifications()->where('type', AccountNotifications::RESIDENT_RESIDENCY_RESET)->sole()->data['message']);
        $this->assertSame('Maria Changed changed their profile and is waiting for residency review.',
            $this->admin->notifications()->where('type', AccountNotifications::ADMIN_RESIDENT_REVIEW)->sole()->data['message']);

        // Pending now: no note. Prompt 08D: further edits tell the admins once more per review round, and never the resident.
        $this->get(route('resident.profile.edit'))->assertOk()->assertDontSee('data-residency-reset-note', false);
        $this->put(route('resident.profile.update'), $this->identity(['last_name' => 'Again']))->assertSessionHasNoErrors();
        $this->put(route('resident.profile.update'), $this->identity(['last_name' => 'Third']))->assertSessionHasNoErrors();
        $this->assertSame(1, $resident->notifications()->count());
        $this->assertSame(['Profile Updated While in Review', 'Residency Review Needed'], $this->admin->notifications()->get()->pluck('data.title')->sort()->values()->all());
    }

    public function test_non_identity_edit_does_not_reset_or_notify(): void
    {
        $resident = $this->approvedResident();
        $this->signIn($resident)->put(route('resident.profile.update'), $this->identity(['contact_number' => '09181234567']))->assertSessionHasNoErrors();
        $this->assertSame(ResidencyStatus::Approved, $resident->fresh()->residency_status);
        $this->assertSame(0, $resident->notifications()->count());
        // Prompt 03g: a contact number change sends admins one informational "contact updated" notice (no review, no number).
        $this->assertSame(0, $this->admin->notifications()->where('type', '!=', AccountNotifications::ADMIN_CONTACT_UPDATED)->count());
        $this->assertSame(1, $this->admin->notifications()->where('type', AccountNotifications::ADMIN_CONTACT_UPDATED)->count());
    }

    // 4. Banner text

    public static function banners(): array
    {
        return [
            'approved' => [ResidencyStatus::Approved, 'You can submit new barangay document requests.'],
            'pending' => [ResidencyStatus::Pending, 'Waiting for the barangay office to review your residency. You can update your profile and track your requests.'],
            'needs correction' => [ResidencyStatus::NeedsCorrection, 'The office asked you to correct your profile. Update it, then choose "Submit for review".'],
            'rejected' => [ResidencyStatus::Rejected, 'Your residency was not approved, so you cannot submit new requests. You can ask the office to review it again.'],
        ];
    }

    #[DataProvider('banners')]
    public function test_residency_banner_text_per_status(ResidencyStatus $status, string $text): void
    {
        $resident = User::factory()->create(['role' => UserRole::Resident, 'is_active' => true, 'residency_status' => $status]);
        $this->signIn($resident)->get(route('resident.profile.edit'))->assertOk()->assertSee($text)
            ->assertDontSee('An Admin must approve your residency');
    }

    // 5. Reactivation

    public function test_reactivation_notifies_and_deactivation_does_not(): void
    {
        $resident = $this->approvedResident();
        $this->signIn($this->admin)->patch(route('admin.users.status', $resident), ['is_active' => '0', 'expected_is_active' => '1'])->assertSessionHasNoErrors();
        $this->assertSame(0, $resident->notifications()->count());
        $this->patch(route('admin.users.status', $resident), ['is_active' => '1', 'expected_is_active' => '0'])->assertSessionHasNoErrors();
        $notice = $resident->notifications()->sole();
        $this->assertSame(AccountNotifications::RESIDENT_ACCOUNT_REACTIVATED, $notice->type);
        $this->assertSame('Your account was reactivated. You can sign in and use SmartBarangay again.', $notice->data['message']);
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_account_notifications_require_the_business_transaction(): void
    {
        $this->expectException(LogicException::class);
        app(AccountNotifications::class)->reactivated($this->approvedResident());
    }

    // 6. Policy notices and privacy

    public function test_register_shows_the_notice_and_requires_privacy_consent(): void
    {
        $this->get(route('register'))->assertOk()->assertSee('Before you register')
            ->assertSee('Verify your email within 7 days')->assertSee('Use your name and address as shown on your documents.')
            ->assertSee('I have read and agree to the')->assertSee(route('privacy'), false);
        $this->post(route('register.store'), [...$this->identity(), 'email' => 'no-consent@example.test',
            'password' => 'Resident123!', 'password_confirmation' => 'Resident123!'])
            ->assertSessionHasErrors(['privacy_consent' => 'Read and agree to the Privacy Notice to create your account.']);
        $this->assertDatabaseMissing('users', ['email' => 'no-consent@example.test']);
    }

    public function test_privacy_notice_is_public_and_marked_as_draft(): void
    {
        $this->get('/privacy')->assertOk()->assertSee('Draft — for review by Barangay Calayo before final use.')
            ->assertSee('Republic Act No. 10173')->assertSee('uploaded', false)->assertSee('barangay record keeping');
        $this->signIn($this->approvedResident())->get(route('privacy'))->assertOk();
    }

    public function test_wizard_confirm_step_explains_what_happens_next(): void
    {
        $resident = $this->approvedResident();
        $service = Service::create(['name' => 'Clearance', 'fee_amount' => '0.00', 'is_active' => true]);
        $schedule = Schedule::create(['date' => '2026-11-25', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 5, 'is_active' => true]);
        $this->signIn($resident)->post(route('resident.reservations.service'), ['service_id' => $service->id])->assertRedirect();
        $this->post(route('resident.reservations.requirements'), ['requirement_signature' => $this->requirementSignature()])->assertRedirect();
        $this->post(route('resident.reservations.schedule.select'), ['schedule_id' => $schedule->id])->assertRedirect(route('resident.reservations.confirm'));
        $this->get(route('resident.reservations.confirm'))->assertOk()->assertSee('What happens next')
            ->assertSee('You get a QR ticket after it is approved.')
            ->assertSee('You can cancel it yourself while it is Pending. After that, you can ask the office to cancel it.')
            ->assertSee('You can have one active request per service.')
            ->assertSee('If you do not come, the request may be cancelled as a missed appointment.');
    }

    // 7. Completed without a certificate configuration keeps working

    public function test_service_without_a_certificate_completes_as_before(): void
    {
        $resident = $this->approvedResident();
        $service = Service::create(['name' => 'No certificate', 'fee_amount' => '0.00', 'is_active' => true]);
        $schedule = Schedule::create(['date' => '2026-11-25', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 5]);
        $reservation = $resident->reservations()->create(['service_id' => $service->id, 'schedule_id' => $schedule->id, 'status' => ReservationStatus::ReadyForPickup]);
        $reservation->forceFill(['fee_snapshot' => '0.00'])->save();
        app(QrTicketIssuer::class)->issue($reservation);
        $reservation->checkinLogs()->create(['verification_result' => 'checked_in', 'verified_at' => now(), 'verified_by' => $this->admin->id]);
        $this->signIn($this->admin)->get(route('admin.reservations.show', $reservation))->assertOk()->assertDontSee('Print the certificate first.');
        $this->patch(route('admin.reservations.status', $reservation), ['expected_status' => 'ready_for_pickup', 'status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame(ReservationStatus::Completed, $reservation->fresh()->status);
    }

    // 8. Live update summary

    public function test_summary_returns_only_own_unread_items_with_minimal_fields(): void
    {
        $resident = $this->approvedResident();
        $other = User::factory()->create(['role' => UserRole::Resident, 'is_active' => true]);
        foreach (range(1, 6) as $i) {
            $resident->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'resident.request_submitted', 'event_key' => 'test:'.$i,
                'data' => ['title' => 'Title '.$i, 'message' => 'Message '.$i, 'reservation_id' => $i, 'service_label' => 'Secret label'],
                'created_at' => now()->addSeconds($i), 'updated_at' => now()]);
        }
        $resident->notifications()->where('event_key', 'test:1')->update(['read_at' => now()]);
        $other->notifications()->create(['id' => (string) Str::uuid(), 'type' => 'resident.request_submitted', 'event_key' => 'other',
            'data' => ['title' => 'Not yours', 'message' => 'x'], 'created_at' => now()->addMinute(), 'updated_at' => now()]);

        $json = $this->signIn($resident)->getJson(route('resident.notifications.summary'))->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->assertSame(5, $json['unread']);
        $this->assertCount(5, $json['items']);
        $this->assertSame(['id', 'title', 'message', 'created_at', 'reservation_id'], array_keys($json['items'][0]));
        $this->assertSame('Title 6', $json['items'][0]['title']);
        $this->assertSame(6, $json['items'][0]['reservation_id']);
        $this->assertNotContains('Not yours', array_column($json['items'], 'title'));
        $this->assertStringNotContainsString('Secret label', json_encode($json));
    }

    public function test_summary_requires_auth_role_and_is_throttled(): void
    {
        $resident = $this->approvedResident();
        $this->getJson(route('resident.notifications.summary'))->assertUnauthorized();
        $this->signIn($resident)->getJson(route('admin.notifications.summary'))->assertForbidden();
        $this->signIn($this->admin)->getJson(route('resident.notifications.summary'))->assertForbidden();
        // A fresh rate-limit window (the throttle also counted the requests above).
        $this->travel(2)->minutes();
        $this->signIn($resident);
        for ($i = 0; $i < 60; $i++) {
            $this->getJson(route('resident.notifications.summary'))->assertOk();
        }
        $this->getJson(route('resident.notifications.summary'))->assertStatus(429);
    }

    public function test_bell_carries_the_live_update_hook_only_when_signed_in(): void
    {
        $resident = $this->approvedResident();
        $this->signIn($resident)->get(route('resident.profile.edit'))->assertOk()
            ->assertSee('data-notification-live', false)->assertSee(route('resident.notifications.summary'), false);
        auth()->logout();
        $this->get(route('login'))->assertOk()->assertDontSee('data-notification-live', false);
        $this->get('/privacy')->assertOk()->assertDontSee('data-notification-live', false);
    }
}
