<?php

namespace Tests\Feature;

use App\Enums\NotificationCategory;
use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\CheckinLog;
use App\Models\Reservation;
use App\Models\ReservationPayment;
use App\Models\ResidencyReview;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\Sitio;
use App\Models\User;
use App\Services\AccountNotifications;
use App\Services\AdminAttention;
use App\Services\MessageNotifications;
use App\Services\ReservationNotifications;
use App\Services\ScheduledNotifications;
use App\Support\AttentionItem;
use App\View\Composers\AttentionComposer;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule as ConsoleSchedule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Prompt 03g: attention center, popup, nav badges, residency review box, notification categories and daily commands. */
class AttentionNotificationsTest extends TestCase
{
    private User $admin;

    private Service $service;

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
        // Thursday 2026-12-10, 10:00 Philippine time.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'name' => 'Office Admin']);
        $this->service = Service::create(['name' => 'Report Service', 'fee_amount' => '0.00', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    /** A complete setup: an open slot tomorrow and an active sitio (the active service already has a fee). */
    private function healthySetup(): void
    {
        Schedule::create(['date' => '2026-12-11', 'start_time' => '13:00:00', 'end_time' => '14:00:00', 'capacity' => 5, 'is_active' => true]);
        $sitio = new Sitio;
        $sitio->forceFill(['name' => 'Hulo', 'is_active' => true])->save();
    }

    private function resident(array $attributes = []): User
    {
        return User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, ...$attributes]);
    }

    private function reservation(ReservationStatus $status, string $date, string $start = '09:00:00', string $end = '10:00:00', ?User $owner = null, string $fee = '0.00'): Reservation
    {
        $schedule = Schedule::whereDate('date', $date)->where('start_time', $start)->first()
            ?? Schedule::create(['date' => $date, 'start_time' => $start, 'end_time' => $end, 'capacity' => 20, 'is_active' => true]);
        $reservation = new Reservation;
        $reservation->forceFill(['user_id' => ($owner ?? $this->resident())->id, 'service_id' => $this->service->id,
            'schedule_id' => $schedule->id, 'status' => $status, 'fee_snapshot' => $fee,
            'appointment_date' => $date, 'appointment_start_time' => $start, 'appointment_end_time' => $end])->save();

        return $reservation->fresh();
    }

    private function arrive(Reservation $reservation): void
    {
        $reservation->checkinLogs()->create(['verification_result' => CheckinLog::ARRIVAL, 'verified_at' => now('UTC'), 'verified_by' => $this->admin->id]);
    }

    /** @return array<string, int> */
    private function counts(): array
    {
        return collect(app(AdminAttention::class)->items(fresh: true))->mapWithKeys(fn (AttentionItem $item) => [$item->key => $item->count])->all();
    }

    private function signIn(User $user): static
    {
        $this->flushSession();

        return $this->actingAs($user);
    }

    // 1. Attention items

    public function test_each_item_counts_its_rule_and_links_to_exactly_those_records(): void
    {
        $this->healthySetup();
        $expected = [
            'requests_review' => [$this->reservation(ReservationStatus::Pending, '2026-12-10', '15:00:00', '16:00:00')->id],
            'pickup_unfinished' => [],
            'not_collected' => [],
        ];
        // 08D-4A: "Prepare document" became "Print today": today's certificates for residents who will surely come.
        $today = $this->reservation(ReservationStatus::Approved, '2026-12-10', '16:00:00', '17:00:00');
        $today->forceFill(['document_template_snapshot' => ['version' => 1]])->save();
        $this->reservation(ReservationStatus::Approved, '2026-12-11')->forceFill(['document_template_snapshot' => ['version' => 1]])->save();
        $past = $this->reservation(ReservationStatus::UnderReview, '2026-12-08');
        $expected['requests_review'][] = $past->id;
        $expected['past_not_reviewed'] = [$past->id];
        $this->reservation(ReservationStatus::Approved, '2026-12-15');
        $uncollected = $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-09');
        $endedToday = $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-10', '08:00:00', '09:00:00');
        $expected['not_collected'] = [$uncollected->id, $endedToday->id];
        $arrived = $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-09', '11:00:00', '12:00:00');
        $this->arrive($arrived);
        $expected['pickup_unfinished'] = [$arrived->id];
        $cancelRequested = $this->reservation(ReservationStatus::Approved, '2026-12-12');
        $cancelRequested->cancellationRequests()->create(['open_reservation_id' => $cancelRequested->id, 'requested_by' => $cancelRequested->user_id,
            'reason' => 'No longer needed', 'status' => 'pending', 'requested_at' => now('UTC')]);
        $expected['cancellations'] = [$cancelRequested->id];
        $mismatch = $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-11', '09:00:00', '10:00:00', null, '50.00');
        $payment = new ReservationPayment;
        $payment->forceFill(['reservation_id' => $mismatch->id, 'amount' => '40.00', 'paid_at' => now('UTC'), 'recorded_by' => $this->admin->id])->save();
        $expected['payment_check'] = [$mismatch->id];
        $this->reservation(ReservationStatus::Cancelled, '2026-12-10', '13:00:00', '14:00:00');
        $expected['today'] = [$expected['requests_review'][0], $today->id, $endedToday->id];

        $counts = $this->counts();
        foreach ($expected as $key => $ids) {
            $this->assertSame(count($ids), $counts[$key] ?? 0, $key);
        }
        $this->assertSame(1, $counts['print']);
        $this->assertArrayNotHasKey('setup_schedule', $counts);
        $this->assertArrayNotHasKey('setup_fee', $counts);
        $this->assertArrayNotHasKey('setup_sitio', $counts);
        $this->assertArrayNotHasKey('residents_review', $counts);

        $items = collect(app(AdminAttention::class)->items(fresh: true))->keyBy('key');
        foreach ($expected as $key => $ids) {
            $this->signIn($this->admin)->get($items[$key]->url)->assertOk()->assertViewHas('reservations', function ($page) use ($ids) {
                return collect($page->items())->pluck('id')->sort()->values()->all() === collect($ids)->sort()->values()->all();
            });
        }
        $severities = $items->pluck('severity')->values()->all();
        $this->assertSame($severities, collect($severities)->sortBy(fn ($s) => AttentionItem::SEVERITY_ORDER[$s])->values()->all());
        $this->assertSame('today', $items->keys()->last());
    }

    public function test_setup_items_trigger_and_link_to_their_pages(): void
    {
        $this->service->forceFill(['fee_amount' => null])->save();
        Service::create(['name' => 'Inactive Without Fee', 'fee_amount' => null, 'is_active' => false]);
        Service::create(['name' => 'Priced Service', 'fee_amount' => '25.00', 'is_active' => true]);
        $full = Schedule::create(['date' => '2026-12-11', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 1, 'is_active' => true]);
        $this->reservation(ReservationStatus::Pending, '2026-12-11');
        Schedule::create(['date' => '2026-12-12', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 5, 'is_active' => false]);
        Schedule::create(['date' => '2026-12-20', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 5, 'is_active' => true]);
        $this->assertSame(1, $full->fresh()->occupiedReservations()->count());

        $items = collect(app(AdminAttention::class)->items(fresh: true))->keyBy('key');
        $this->assertSame(['setup_schedule', 'setup_fee', 'setup_sitio'], $items->keys()->take(3)->all());
        $this->assertTrue($items->take(3)->every(fn ($item) => $item->severity === AttentionItem::URGENT));
        $this->assertSame(1, $items['setup_fee']->count);
        $this->signIn($this->admin)->get($items['setup_fee']->url)->assertOk()->assertSee('Showing active services without a fee.')
            ->assertViewHas('services', fn ($page) => collect($page->items())->pluck('name')->all() === ['Report Service']);
        $this->get($items['setup_schedule']->url)->assertOk();
        $this->get($items['setup_sitio']->url)->assertOk();

        Schedule::create(['date' => '2026-12-16', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 2, 'is_active' => true]);
        $sitio = new Sitio;
        $sitio->forceFill(['name' => 'Hulo', 'is_active' => true])->save();
        $this->service->forceFill(['fee_amount' => '0.00'])->save();
        $counts = $this->counts();
        $this->assertArrayNotHasKey('setup_schedule', $counts);
        $this->assertArrayNotHasKey('setup_fee', $counts);
        $this->assertArrayNotHasKey('setup_sitio', $counts);
    }

    public function test_residents_waiting_for_review_split_into_new_and_changed(): void
    {
        $this->healthySetup();
        $new = $this->resident(['residency_status' => ResidencyStatus::Pending, 'name' => 'New Resident']);
        $changed = $this->resident(['residency_status' => ResidencyStatus::Pending, 'name' => 'Changed Resident']);
        $review = new ResidencyReview;
        $review->forceFill(['user_id' => $changed->id, 'reviewed_by' => $this->admin->id, 'from_status' => ResidencyStatus::Pending,
            'to_status' => ResidencyStatus::Approved, 'reviewed_at' => now('UTC')->subDay()])->save();
        $this->resident(['residency_status' => ResidencyStatus::Pending, 'email_verified_at' => null, 'name' => 'Unverified Resident']);
        $this->resident(['residency_status' => ResidencyStatus::Pending, 'is_active' => false, 'name' => 'Inactive Resident']);
        $this->resident(['name' => 'Approved Resident']);

        $item = collect(app(AdminAttention::class)->items(fresh: true))->firstWhere('key', 'residents_review');
        $this->assertSame(2, $item->count);
        $this->assertSame(AttentionItem::ACTION, $item->severity);
        $this->assertSame('1 new account · 1 changed profile', $item->reason);
        $this->signIn($this->admin)->get($item->url)->assertOk()
            ->assertViewHas('users', fn ($page) => collect($page->items())->pluck('id')->sort()->values()->all() === collect([$new->id, $changed->id])->sort()->values()->all());
        $this->get(route('admin.users.index', ['review' => 'new']))->assertViewHas('users', fn ($page) => collect($page->items())->pluck('id')->all() === [$new->id]);
        $this->get(route('admin.users.index', ['review' => 'changed']))->assertViewHas('users', fn ($page) => collect($page->items())->pluck('id')->all() === [$changed->id]);
        $this->get(route('admin.users.index', ['review' => 'other']))->assertSessionHasErrors('review');
    }

    // 2. Dashboard panel and query budget

    public function test_dashboard_shows_the_panel_or_all_caught_up(): void
    {
        $this->healthySetup();
        $this->signIn($this->admin)->get(route('admin.home'))->assertOk()
            ->assertSee('Needs your attention')->assertSee('All caught up.')->assertSee('data-attention-empty', false);

        $this->service->forceFill(['fee_amount' => null])->save();
        $this->reservation(ReservationStatus::Pending, '2026-12-11');
        $this->signIn($this->admin)->get(route('admin.home'))->assertOk()->assertDontSee('All caught up.')
            ->assertSeeInOrder(['Setup: active service without a fee', 'Fix setup', 'Requests waiting for review', 'Open list'])
            ->assertSee('data-attention-item="requests_review"', false);
    }

    public function test_admin_dashboard_query_count_does_not_grow_with_records(): void
    {
        $this->healthySetup();
        $measure = function (): int {
            DB::enableQueryLog();
            DB::flushQueryLog();
            $this->signIn($this->admin)->withSession([AttentionComposer::POPUP_SESSION_KEY => true])->get(route('admin.home'))->assertOk();
            $count = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $count;
        };
        $seed = function () {
            $this->reservation(ReservationStatus::Pending, '2026-12-10', '15:00:00', '16:00:00');
            $this->arrive($this->reservation(ReservationStatus::ReadyForPickup, '2026-12-09', '11:00:00', '12:00:00'));
            $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-08');
            $this->resident(['residency_status' => ResidencyStatus::Pending]);
        };
        $seed();
        $small = $measure();
        for ($i = 0; $i < 8; $i++) {
            $seed();
        }
        $this->assertSame($small, $measure());
        // Prompt 06B: the redesigned dashboard reads this month's requests, today's sessions and today's agenda
        // (with its resident, service, slot and arrival) instead of the recent list and resident total (30 -> 31).
        // Prompt 08B: one more attention count, "Past appointment, not ready" (31 -> 32).
        // Prompt 08D: four more counts (messages, resubmitted, requests of rejected and of deactivated residents) (32 -> 36).
        // 08D-4B: how many of the waiting requests were corrected by their resident (36 -> 37).
        $this->assertLessThanOrEqual(37, $small);
    }

    // 3. Login popup

    public function test_popup_is_shown_once_after_sign_in_with_accessible_markup(): void
    {
        $this->healthySetup();
        $this->reservation(ReservationStatus::Pending, '2026-12-11');
        $this->post(route('login'), ['email' => $this->admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.home'))->assertSessionHas(AttentionComposer::POPUP_SESSION_KEY, true);
        $this->get(route('admin.home'))->assertOk()
            ->assertSee('data-attention-popup', false)->assertSee('role="dialog"', false)->assertSee('aria-modal="true"', false)
            ->assertSee('aria-labelledby="attention-popup-title"', false)->assertSee('id="attention-popup-title"', false)
            ->assertSee('Go to dashboard')->assertSee('data-bs-dismiss="modal"', false)
            ->assertSee('Requests waiting for review')->assertSessionMissing(AttentionComposer::POPUP_SESSION_KEY);
        $this->get(route('admin.reservations.index'))->assertOk()->assertDontSee('data-attention-popup', false);
        $this->get(route('admin.home'))->assertOk()->assertDontSee('data-attention-popup', false);

        // A session that did not come from the sign-in form (or already saw it) never builds the popup.
        $this->signIn($this->admin)->get(route('admin.home'))->assertOk()->assertDontSee('data-attention-popup', false);
    }

    public function test_popup_is_not_shown_without_items_to_residents_or_on_scanner_pages(): void
    {
        $this->healthySetup();
        $this->reservation(ReservationStatus::Approved, '2026-12-15');
        // No urgent or action item exists, so no popup; the sign-in marker is still consumed.
        $this->signIn($this->admin)->withSession([AttentionComposer::POPUP_SESSION_KEY => true])->get(route('admin.home'))
            ->assertOk()->assertDontSee('data-attention-popup', false)->assertSessionMissing(AttentionComposer::POPUP_SESSION_KEY);

        $resident = $this->resident();
        $this->reservation(ReservationStatus::Pending, '2026-12-11', '09:00:00', '10:00:00', $resident);
        $this->post(route('logout'));
        $this->post(route('login'), ['email' => $resident->email, 'password' => 'password'])
            ->assertSessionMissing(AttentionComposer::POPUP_SESSION_KEY);
        $this->get(route('resident.home'))->assertOk()->assertDontSee('data-attention-popup', false);

        // The scanner pages keep the marker, so the popup waits for the next normal admin page.
        $this->signIn($this->admin)->withSession([AttentionComposer::POPUP_SESSION_KEY => true])->get(route('admin.qr-verification.index'))
            ->assertOk()->assertDontSee('data-attention-popup', false)->assertSessionHas(AttentionComposer::POPUP_SESSION_KEY, true);
        $this->get(route('admin.iot-dashboard.index'))->assertDontSee('data-attention-popup', false)
            ->assertSessionHas(AttentionComposer::POPUP_SESSION_KEY, true);
        $this->get(route('admin.home'))->assertOk()->assertSee('data-attention-popup', false)->assertSee('Requests waiting for review');
    }

    // 4. Nav badges

    public function test_nav_badges_show_counts_with_labels_and_hide_at_zero(): void
    {
        $this->healthySetup();
        $this->signIn($this->admin)->withSession([AttentionComposer::POPUP_SESSION_KEY => true])->get(route('admin.home'))
            ->assertOk()->assertDontSee('data-nav-badge', false);

        $this->reservation(ReservationStatus::Pending, '2026-12-11');
        $this->reservation(ReservationStatus::UnderReview, '2026-12-11');
        $this->resident(['residency_status' => ResidencyStatus::Pending]);
        $response = $this->signIn($this->admin)->withSession([AttentionComposer::POPUP_SESSION_KEY => true])->get(route('admin.schedules.calendar'))->assertOk();
        $response->assertSee(', 2 waiting for review', false)->assertSee(', 1 waiting for review', false);
        $this->assertSame(2, substr_count($response->getContent(), 'data-nav-badge'));
        $this->signIn($this->resident())->get(route('resident.home'))->assertOk()->assertDontSee('data-nav-badge', false);
    }

    // 5. Residency review box

    public function test_resident_page_shows_review_box_with_old_and_new_values(): void
    {
        $new = $this->resident(['residency_status' => ResidencyStatus::Pending]);
        $this->signIn($this->admin)->get(route('admin.users.show', $new))->assertOk()
            ->assertSee('data-residency-review-box', false)->assertSee('Waiting for your review')
            ->assertSee('New account: this resident has not been reviewed before.')
            ->assertSee('Save residency decision')->assertSee('Profile corrections requested');
        $this->assertSame(1, substr_count($this->get(route('admin.users.show', $new))->getContent(), 'data-residency-form'));

        $resident = $this->resident(['first_name' => 'Maria', 'last_name' => 'Synthetic', 'name' => 'Maria Synthetic']);
        $resident->profile()->make()->forceFill(['birthdate' => '2000-01-01', 'house_unit_number' => '12', 'address_street' => 'Coastal Road'])->save();
        $review = new ResidencyReview;
        $review->forceFill(['user_id' => $resident->id, 'reviewed_by' => $this->admin->id, 'from_status' => ResidencyStatus::Pending,
            'to_status' => ResidencyStatus::Approved, 'reviewed_at' => now('UTC')->subDay()])->save();
        $this->signIn($resident->fresh())->put(route('resident.profile.update'), ['first_name' => 'Maria', 'last_name' => 'Renamed',
            'birthdate' => '2000-01-01', 'contact_number' => '09171234567', 'house_unit_number' => '12', 'address_street' => 'Coastal Road'])
            ->assertSessionHasNoErrors();
        $this->assertSame(ResidencyStatus::Pending, $resident->fresh()->residency_status);

        $this->signIn($this->admin)->get(route('admin.users.show', $resident))->assertOk()
            ->assertSee('Changed since last approval')->assertSee('Last name:')->assertSee('Synthetic → Renamed')
            ->assertSee('data-residency-review-box', false);

        $approved = $this->resident();
        $this->get(route('admin.users.show', $approved))->assertOk()->assertDontSee('data-residency-review-box', false)
            ->assertSee('data-residency-form', false);
    }

    // 6. Notifications: categories and the new admin notices

    public function test_every_notification_type_has_exactly_one_category(): void
    {
        $types = [...ReservationNotifications::typesFor($this->admin), ...ReservationNotifications::typesFor($this->resident()),
            ...AccountNotifications::RESIDENT_TYPES, ...AccountNotifications::ADMIN_TYPES, ...MessageNotifications::TYPES,
            ScheduledNotifications::ADMIN_DAILY_SUMMARY, ScheduledNotifications::RESIDENT_APPOINTMENT_REMINDER, ScheduledNotifications::RESIDENT_PICKUP_REMINDER];
        foreach (array_unique($types) as $type) {
            $matches = array_filter(NotificationCategory::cases(), fn ($category) => in_array($type, $category->types(), true));
            $this->assertCount(1, $matches, $type);
        }
        $this->assertSame(NotificationCategory::Followups, NotificationCategory::forType('admin.cancellation_requested'));
        $this->assertSame(NotificationCategory::System, NotificationCategory::forType(ScheduledNotifications::ADMIN_DAILY_SUMMARY));
        $this->assertSame(['Reservations', 'Accounts', 'Messages', 'Follow-ups', 'System'], array_map(fn ($c) => $c->label(), NotificationCategory::cases()));
    }

    public function test_notifications_page_filters_by_category_and_keeps_all_and_unread(): void
    {
        foreach ([['admin.new_reservation', 'New Reservation', null], ['admin.resident_review', 'Residency Review Needed', null],
            ['admin.cancellation_requested', 'Cancellation Requested', now()], [ScheduledNotifications::ADMIN_DAILY_SUMMARY, 'Daily Summary', null]] as $i => [$type, $title, $read]) {
            $this->admin->notifications()->create(['id' => (string) Str::uuid(), 'type' => $type, 'event_key' => 'test:'.$i,
                'data' => ['title' => $title, 'message' => $title.' message'], 'read_at' => $read]);
        }
        $page = fn (array $query) => $this->signIn($this->admin)->withSession([AttentionComposer::POPUP_SESSION_KEY => true])->get(route('admin.notifications.index', $query))->assertOk();
        $page([])->assertSee('All categories')->assertSee('Follow-ups')->assertSee('New Reservation')->assertSee('Daily Summary')
            ->assertSee('data-notification-category="system"', false)->assertSee('Open dashboard');
        // The bell preview in the header always lists the newest items, so the list itself is checked through the view data.
        $listed = fn (array $types) => fn ($page) => collect($page->items())->pluck('type')->sort()->values()->all() === collect($types)->sort()->values()->all();
        $page(['category' => 'accounts'])->assertViewHas('notifications', $listed(['admin.resident_review']));
        $page(['category' => 'followups', 'filter' => 'unread'])->assertSee('Nothing in Follow-ups yet.')->assertViewHas('notifications', $listed([]));
        $page(['category' => 'followups'])->assertViewHas('notifications', $listed(['admin.cancellation_requested']));
        $page(['category' => 'system'])->assertViewHas('notifications', $listed([ScheduledNotifications::ADMIN_DAILY_SUMMARY]));
        $page(['filter' => 'unread'])->assertViewHas('notifications', $listed(['admin.new_reservation', 'admin.resident_review', ScheduledNotifications::ADMIN_DAILY_SUMMARY]));
        $this->get(route('admin.notifications.index', ['category' => 'secret']))->assertSessionHasErrors('category');

        $summary = $this->admin->notifications()->where('type', ScheduledNotifications::ADMIN_DAILY_SUMMARY)->sole();
        $this->post(route('admin.notifications.open', $summary->id))->assertRedirect(route('admin.home'));
    }

    public function test_contact_and_photo_changes_notify_admins_without_values(): void
    {
        $resident = $this->resident(['first_name' => 'Maria', 'last_name' => 'Synthetic', 'name' => 'Maria Synthetic', 'contact_number' => '09171234567']);
        $resident->profile()->make()->forceFill(['birthdate' => '2000-01-01', 'house_unit_number' => '12', 'address_street' => 'Coastal Road'])->save();
        $this->signIn($resident->fresh())->put(route('resident.profile.update'), ['first_name' => 'Maria', 'last_name' => 'Synthetic',
            'birthdate' => '2000-01-01', 'contact_number' => '09998887766', 'house_unit_number' => '12', 'address_street' => 'Coastal Road'])
            ->assertSessionHasNoErrors();
        $contact = $this->admin->notifications()->where('type', AccountNotifications::ADMIN_CONTACT_UPDATED)->sole();
        $this->assertSame('Maria Synthetic updated their contact number.', $contact->data['message']);
        $this->assertStringNotContainsString('0999', json_encode($contact->data));
        $this->assertSame(NotificationCategory::Accounts, NotificationCategory::forType($contact->type));
        $this->assertSame(ResidencyStatus::Approved, $resident->fresh()->residency_status);

        // Saving the same number again is not a change.
        $this->put(route('resident.profile.update'), ['first_name' => 'Maria', 'last_name' => 'Synthetic',
            'birthdate' => '2000-01-01', 'contact_number' => '09998887766', 'house_unit_number' => '12', 'address_street' => 'Coastal Road'])->assertSessionHasNoErrors();
        $this->assertSame(1, $this->admin->notifications()->where('type', AccountNotifications::ADMIN_CONTACT_UPDATED)->count());

        $this->post(route('resident.profile.picture.update'), ['profile_picture' => UploadedFile::fake()->image('me.jpg', 200, 200)])->assertSessionHasNoErrors();
        $photo = $this->admin->notifications()->where('type', AccountNotifications::ADMIN_PHOTO_UPDATED)->sole();
        $this->assertSame('Maria Synthetic updated their profile photo.', $photo->data['message']);
        $this->assertStringNotContainsString('profile-pictures', json_encode($photo->data));
        $this->assertSame(['resident_user_id', 'category', 'title', 'message'], array_keys($photo->data));
        $this->signIn($this->admin)->post(route('admin.notifications.open', $photo->id))->assertRedirect(route('admin.users.show', $resident));

        // An admin changing their own contact number or photo notifies nobody.
        $this->signIn($this->admin)->post(route('admin.profile.picture.update'), ['profile_picture' => UploadedFile::fake()->image('a.jpg', 200, 200)])->assertSessionHasNoErrors();
        $this->assertSame(2, $this->admin->notifications()->count());
    }

    // 7. Daily summary and reminders

    public function test_daily_summary_goes_once_per_day_to_each_notifiable_admin(): void
    {
        $this->healthySetup();
        $second = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true]);
        $inactive = User::factory()->create(['role' => UserRole::Admin, 'is_active' => false]);
        $resident = $this->resident();
        $this->reservation(ReservationStatus::Pending, '2026-12-10', '15:00:00', '16:00:00');
        $this->resident(['residency_status' => ResidencyStatus::Pending]);

        $this->artisan('smartbarangay:admin-daily-summary')->expectsOutput('Admin summaries created: 2')->assertSuccessful();
        foreach ([$this->admin, $second] as $admin) {
            $notice = $admin->notifications()->sole();
            $this->assertSame(ScheduledNotifications::ADMIN_DAILY_SUMMARY, $notice->type);
            $this->assertSame('Today: 1 appointment · 1 request to review · 1 resident to review.', $notice->data['message']);
            $this->assertSame('system:daily-summary:2026-12-10', $notice->event_key);
        }
        $this->assertSame(0, $inactive->notifications()->count());
        $this->assertSame(0, $resident->notifications()->count());
        $this->artisan('smartbarangay:admin-daily-summary')->expectsOutput('Admin summaries created: 0')->assertSuccessful();
        $this->assertSame(1, $this->admin->notifications()->count());

        $this->travelTo(CarbonImmutable::parse('2026-12-11 07:00:00', 'Asia/Manila'));
        $this->artisan('smartbarangay:admin-daily-summary')->expectsOutput('Admin summaries created: 2')->assertSuccessful();
        $this->assertSame(2, $this->admin->notifications()->count());
    }

    public function test_daily_summary_is_skipped_when_only_info_or_nothing_needs_attention(): void
    {
        $this->healthySetup();
        $this->artisan('smartbarangay:admin-daily-summary')->expectsOutput('Admin summaries created: 0')->assertSuccessful();
        $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-10', '15:00:00', '16:00:00');
        $this->assertSame(['today' => 1], $this->counts());
        $this->artisan('smartbarangay:admin-daily-summary')->expectsOutput('Admin summaries created: 0')->assertSuccessful();
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_summary_message_wording(): void
    {
        $item = fn (string $key, int $count) => new AttentionItem($key, $key, $count, AttentionItem::ACTION, '', '/', '');
        $this->assertSame('Today: 4 appointments · 5 requests to review · 3 residents to review · 2 documents not collected.',
            ScheduledNotifications::summaryMessage([$item('not_collected', 2), $item('residents_review', 3), $item('today', 4), $item('requests_review', 5)]));
        $this->assertSame('Today: no open schedule in the next 7 days · 1 service without a fee.',
            ScheduledNotifications::summaryMessage([$item('setup_schedule', 1), $item('setup_fee', 1)]));
    }

    public function test_resident_reminders_go_once_per_reservation_with_exact_text(): void
    {
        $owner = $this->resident();
        $approved = $this->reservation(ReservationStatus::Approved, '2026-12-11', '09:00:00', '10:00:00', $owner);
        $ready = $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-11', '14:30:00', '15:30:00', $owner);
        $this->reservation(ReservationStatus::Pending, '2026-12-11', '11:00:00', '12:00:00', $owner);
        $this->reservation(ReservationStatus::Cancelled, '2026-12-11', '13:00:00', '14:00:00', $owner);
        // No recorded Ready time: the appointment day counts instead. Day 3 is due, one day later is not.
        $uncollected = $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-07', '09:00:00', '10:00:00', $owner);
        $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-09', '09:00:00', '10:00:00', $owner);
        $this->arrive($this->reservation(ReservationStatus::ReadyForPickup, '2026-12-08', '09:00:00', '10:00:00', $owner));
        $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-10', '08:00:00', '09:00:00', $owner);
        $this->reservation(ReservationStatus::Cancelled, '2026-12-07', '09:00:00', '10:00:00', $owner);

        $this->artisan('smartbarangay:resident-reminders')->expectsOutput('Appointment reminders created: 2')
            ->expectsOutput('Pickup reminders created: 1')->assertSuccessful();
        $messages = $owner->notifications()->get()->mapWithKeys(fn ($n) => [$n->data['reservation_id'] => [$n->type, $n->data['message']]]);
        $this->assertSame([ScheduledNotifications::RESIDENT_APPOINTMENT_REMINDER,
            'Reminder: your Report Service appointment is tomorrow, December 11, 2026 at 9:00 AM. Your document is still being prepared. You will be notified when it is ready for pickup.'], $messages[$approved->id]);
        $this->assertSame('Reminder: your Report Service appointment is tomorrow, December 11, 2026 at 2:30 PM. Bring your QR ticket and a valid ID. Will you come?', $messages[$ready->id][1]);
        $this->assertSame([ScheduledNotifications::RESIDENT_PICKUP_REMINDER,
            'Your Report Service document is waiting at the Barangay Calayo hall. Please collect it during office hours. Bring your QR ticket and a valid ID.'], $messages[$uncollected->id]);
        $this->assertCount(3, $messages);
        $this->assertSame(0, $this->admin->notifications()->count());

        $this->artisan('smartbarangay:resident-reminders')->expectsOutput('Appointment reminders created: 0')
            ->expectsOutput('Pickup reminders created: 0')->assertSuccessful();
        $this->assertSame(3, $owner->notifications()->count());
        $notice = $owner->notifications()->where('data->reservation_id', $approved->id)->sole();
        $this->signIn($owner)->post(route('resident.notifications.open', $notice->id))->assertRedirect(route('resident.reservations.show', $approved));
    }

    public function test_commands_are_scheduled_daily_in_philippine_time(): void
    {
        $events = collect(app(ConsoleSchedule::class)->events());
        foreach (['smartbarangay:admin-daily-summary' => '0 7 * * *', 'smartbarangay:resident-reminders' => '0 18 * * *'] as $command => $expression) {
            $event = $events->first(fn ($event) => str_contains((string) $event->command, $command));
            $this->assertNotNull($event, $command);
            $this->assertSame($expression, $event->expression);
            $this->assertSame('Asia/Manila', (string) $event->timezone);
            $this->assertTrue($event->withoutOverlapping);
        }
    }

    // 8. Resident dashboard attention items

    public function test_resident_attention_items_appear_only_when_they_apply(): void
    {
        $this->healthySetup();
        $resident = $this->resident();
        $resident->profile()->make()->forceFill(['sitio_id' => Sitio::first()->id])->save();
        $this->signIn($resident)->get(route('resident.home'))->assertOk()->assertDontSee('data-attention-panel', false)
            ->assertSee('You can submit new barangay document requests.');

        $this->reservation(ReservationStatus::Approved, '2026-12-11', '09:00:00', '10:00:00', $resident);
        $this->reservation(ReservationStatus::ReadyForPickup, '2026-12-10', '15:00:00', '16:00:00', $resident);
        $this->signIn($resident)->get(route('resident.home'))->assertOk()->assertSee('data-attention-panel', false)
            ->assertSeeInOrder(['Your document is ready — visit the barangay hall', 'Upcoming appointment: Dec 10, 2026, 3:00 PM'])
            ->assertSee('Open QR tickets')->assertSee('View request');

        $correction = $this->resident(['residency_status' => ResidencyStatus::NeedsCorrection, 'residency_revision' => 1]);
        $review = new ResidencyReview;
        $review->forceFill(['user_id' => $correction->id, 'reviewed_by' => $this->admin->id, 'from_status' => ResidencyStatus::Pending,
            'to_status' => ResidencyStatus::NeedsCorrection, 'resident_message' => 'Please add your house number.', 'reviewed_at' => now('UTC')])->save();
        $this->signIn($correction)->get(route('resident.home'))->assertOk()->assertSee('Profile corrections requested')
            ->assertSee('Please add your house number.')->assertSee('Correct my profile')->assertSee('Choose your sitio')
            ->assertSee('Choose your sitio in your profile so your address is complete.')->assertDontSee('Pending residency review');

        $pending = $this->resident(['residency_status' => ResidencyStatus::Pending]);
        $pending->profile()->make()->forceFill(['sitio_id' => Sitio::first()->id])->save();
        $this->signIn($pending)->get(route('resident.home'))->assertOk()->assertSee('Pending residency review')
            ->assertDontSee('Profile corrections requested')->assertDontSee('Choose your sitio');
    }
}
