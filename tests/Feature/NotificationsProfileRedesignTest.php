<?php

namespace Tests\Feature;

use App\Enums\ReservationStatus;
use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\Schedule;
use App\Models\Service;
use App\Models\User;
use App\Services\AccountNotifications;
use App\View\Composers\AttentionComposer;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/** Bell menu, notifications page, attention popup, profile sections and settings. */
class NotificationsProfileRedesignTest extends TestCase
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
        // Thursday 2026-12-10, 10:00 Philippine time.
        $this->travelTo(CarbonImmutable::parse('2026-12-10 10:00:00', 'Asia/Manila'));
        $this->admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'name' => 'Office Admin']);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        DB::disconnect('sqlite');
        parent::tearDown();
    }

    private function resident(array $attributes = []): User
    {
        return User::factory()->residencyApproved()->create(['role' => UserRole::Resident, 'is_active' => true, ...$attributes]);
    }

    private function notify(User $user, string $title, string $type, CarbonImmutable $at, bool $read = false): DatabaseNotification
    {
        $notification = $user->notifications()->create(['id' => (string) Str::uuid(), 'event_key' => 'fixture:'.Str::uuid(),
            'type' => $type, 'data' => ['title' => $title, 'message' => 'Message for '.$title, 'reservation_id' => null],
            'read_at' => $read ? $at : null]);
        $notification->forceFill(['created_at' => $at, 'updated_at' => $at])->save();

        return $notification;
    }

    /** The HTML of the bell menu only. */
    private function bellMenu(TestResponse $response): string
    {
        $html = $response->getContent();
        $start = strpos($html, 'id="notification-preview"');
        $this->assertNotFalse($start);

        return substr($html, $start, strpos($html, 'View all notifications', $start) - $start);
    }

    /** The HTML of the notifications page list only (the bell menu also lists read items). */
    private function pageList(TestResponse $response): string
    {
        $html = $response->assertOk()->getContent();

        return substr($html, (int) strpos($html, 'class="nf-toolbar"'));
    }

    /** Values a section form would post, read from the rendered page (hidden stored values plus visible fields). */
    private function sectionPayload(string $html, string $section): array
    {
        $this->assertSame(1, preg_match('/<form[^>]*data-profile-section="'.$section.'"[^>]*>(.*?)<\/form>/s', $html, $form));
        $payload = [];
        preg_match_all('/<input[^>]*name="([a-z_]+)"[^>]*value="([^"]*)"/', $form[1], $inputs, PREG_SET_ORDER);
        foreach ($inputs as [, $name, $value]) {
            $payload[$name] = html_entity_decode($value, ENT_QUOTES);
        }
        preg_match_all('/<select[^>]*name="([a-z_]+)"[^>]*>(.*?)<\/select>/s', $form[1], $selects, PREG_SET_ORDER);
        foreach ($selects as [, $name, $options]) {
            $payload[$name] = preg_match('/<option value="([^"]*)"\s+selected/', $options, $selected) ? $selected[1] : '';
        }
        preg_match_all('/<textarea[^>]*name="([a-z_]+)"[^>]*>(.*?)<\/textarea>/s', $form[1], $areas, PREG_SET_ORDER);
        foreach ($areas as [, $name, $value]) {
            $payload[$name] = html_entity_decode($value, ENT_QUOTES);
        }
        unset($payload['_token'], $payload['_method']);

        return $payload;
    }

    private function structuredResident(): User
    {
        $resident = $this->resident();
        $resident->forceFill(['first_name' => 'Maria', 'last_name' => 'Synthetic', 'name' => 'Maria Synthetic', 'contact_number' => '09171234567'])->save();
        $resident->profile()->make()->forceFill(['birthdate' => '2000-01-01', 'address_street' => 'Coastal Road'])->save();

        return $resident->fresh();
    }

    // 1. Bell menu

    public function test_bell_menu_lists_the_five_newest_with_unread_state_and_mark_all(): void
    {
        $resident = $this->resident();
        $now = CarbonImmutable::now();
        foreach (range(1, 7) as $i) {
            $this->notify($resident, 'Update '.$i, 'resident.request_submitted', $now->subMinutes(10 - $i), $i === 6);
        }

        $menu = $this->bellMenu($this->actingAs($resident)->get(route('resident.home'))->assertOk());
        $this->assertSame(5, substr_count($menu, 'nf-menu-item'));
        foreach ([7, 6, 5, 4, 3] as $i) {
            $this->assertStringContainsString('Update '.$i, $menu);
        }
        $this->assertStringNotContainsString('Update 2<', $menu);
        $this->assertStringNotContainsString('Update 1<', $menu);
        $this->assertSame(4, substr_count($menu, 'Unread.'));
        $this->assertStringContainsString('6 unread', $menu);
        $this->assertStringContainsString('action="'.route('resident.notifications.read-all').'"', $menu);
        $this->assertStringContainsString('Mark all as read', $menu);

        $this->post(route('resident.notifications.read-all'))->assertRedirect();
        $menu = $this->bellMenu($this->get(route('resident.home')));
        $this->assertStringNotContainsString('Mark all as read', $menu);
        $this->assertStringNotContainsString('Unread.', $menu);
        $this->assertStringContainsString('0 unread', $menu);
    }

    public function test_bell_menu_empty_state(): void
    {
        $menu = $this->bellMenu($this->actingAs($this->resident())->get(route('resident.home'))->assertOk());
        $this->assertStringContainsString('No notifications yet.', $menu);
        $this->assertStringNotContainsString('nf-menu-item', $menu);
    }

    // 2. Notifications page

    public function test_page_groups_by_day_and_filters_by_read_state_and_category_for_both_roles(): void
    {
        foreach ([[UserRole::Resident, $this->resident(), 'resident.request_submitted', 'resident.cancellation_review'],
            [UserRole::Admin, $this->admin, 'admin.new_reservation', 'admin.cancellation_requested']] as [$role, $user, $requestType, $followupType]) {
            $now = CarbonImmutable::now();
            $this->notify($user, 'Fresh today', $requestType, $now->subHour());
            $this->notify($user, 'From yesterday', $followupType, $now->subDay(), true);
            $this->notify($user, 'Long ago', $requestType, $now->subDays(9), true);
            $prefix = $role->value.'.notifications.';

            $this->actingAs($user)->get(route($prefix.'index'))->assertOk()
                ->assertSeeInOrder(['Today', 'Fresh today', 'Yesterday', 'From yesterday', 'Earlier', 'Long ago'])
                ->assertSee('data-notification-chip="followups"', false)->assertSee('All categories');

            $list = $this->pageList($this->get(route($prefix.'index', ['filter' => 'unread'])));
            $this->assertStringContainsString('Fresh today', $list);
            $this->assertStringNotContainsString('From yesterday', $list);
            $this->assertStringNotContainsString('Long ago', $list);

            $list = $this->pageList($this->get(route($prefix.'index', ['category' => 'followups'])));
            $this->assertStringContainsString('From yesterday', $list);
            $this->assertStringNotContainsString('Fresh today', $list);
            $this->assertStringNotContainsString('Long ago', $list);

            $this->get(route($prefix.'index', ['category' => 'system']))->assertOk()
                ->assertSee('Nothing in System yet.');
            $this->get(route($prefix.'index', ['filter' => 'unread', 'category' => 'followups']))->assertOk()
                ->assertSee('You&#039;re all caught up.', false);
        }
    }

    public function test_page_paginates_links_by_role_and_shows_only_own_notifications(): void
    {
        foreach ([[$this->resident(), 'resident'], [$this->admin, 'admin']] as [$user, $role]) {
            $now = CarbonImmutable::now();
            foreach (range(1, 18) as $i) {
                $this->notify($user, sprintf('%s item %02d', $role, $i), $role === 'admin' ? 'admin.new_reservation' : 'resident.request_submitted', $now->subMinutes(100 - $i));
            }
            $first = $this->actingAs($user)->get(route($role.'.notifications.index'))->assertOk();
            $this->assertSame(15, substr_count($first->getContent(), 'class="nf-item'));
            $first->assertSee(sprintf('%s item 18', $role))->assertDontSee(sprintf('%s item 03', $role))
                ->assertSee('action="'.route($role.'.notifications.open', $user->notifications()->latest()->first()->id).'"', false)
                ->assertSee('Open request');
            $second = $this->get(route($role.'.notifications.index', ['page' => 2]))->assertOk();
            $this->assertSame(3, substr_count($second->getContent(), 'class="nf-item'));
            $second->assertSee(sprintf('%s item 01', $role));
        }

        $other = $this->resident();
        $foreign = $this->notify($other, 'Somebody else', 'resident.request_submitted', CarbonImmutable::now());
        $resident = User::where('role', UserRole::Resident)->whereKeyNot($other->id)->first();
        $this->actingAs($resident)->get(route('resident.notifications.index'))->assertDontSee('Somebody else');
        $this->post(route('resident.notifications.read', $foreign->id))->assertNotFound();
        $this->assertNull($foreign->fresh()->read_at);
    }

    public function test_mark_one_and_mark_all_as_read(): void
    {
        $resident = $this->resident();
        $one = $this->notify($resident, 'First', 'resident.request_submitted', CarbonImmutable::now()->subMinutes(2));
        $two = $this->notify($resident, 'Second', 'resident.request_submitted', CarbonImmutable::now()->subMinute());

        $this->actingAs($resident)->get(route('resident.notifications.index'))
            ->assertSee('Mark First as read')->assertSee('action="'.route('resident.notifications.read-all').'"', false);
        $this->post(route('resident.notifications.read', $one->id))->assertRedirect();
        $this->assertNotNull($one->fresh()->read_at);
        $this->assertNull($two->fresh()->read_at);

        $this->post(route('resident.notifications.read-all'))->assertRedirect();
        $this->assertNotNull($two->fresh()->read_at);
        $this->get(route('resident.notifications.index'))->assertDontSee('Mark Second as read')
            ->assertDontSee('action="'.route('resident.notifications.read-all').'"', false);
    }

    // 4. Attention popup and panel

    public function test_attention_popup_is_ordered_with_remind_me_later_and_never_on_iot_or_qr_pages(): void
    {
        $service = Service::create(['name' => 'Popup Service', 'fee_amount' => '0.00', 'is_active' => true]);
        $schedule = Schedule::create(['date' => '2026-12-11', 'start_time' => '09:00:00', 'end_time' => '10:00:00', 'capacity' => 5, 'is_active' => true]);
        $reservation = new Reservation;
        $reservation->forceFill(['user_id' => $this->resident()->id, 'service_id' => $service->id, 'schedule_id' => $schedule->id,
            'status' => ReservationStatus::Pending, 'fee_snapshot' => '0.00', 'appointment_date' => '2026-12-11',
            'appointment_start_time' => '09:00:00', 'appointment_end_time' => '10:00:00'])->save();

        foreach (['admin.qr-verification.index', 'admin.iot-dashboard.index', 'admin.iot-scanner.devices'] as $route) {
            $this->actingAs($this->admin)->withSession([AttentionComposer::POPUP_SESSION_KEY => true])->get(route($route))
                ->assertDontSee('data-attention-popup', false)->assertDontSee('Remind me later');
        }

        $html = $this->withSession([AttentionComposer::POPUP_SESSION_KEY => true])->get(route('admin.home'))->assertOk()
            ->assertSee('data-attention-popup', false)->assertSee('Remind me later')->assertSee('Go to dashboard')
            ->assertSee('<ol class="sb-attention-list">', false)->assertDontSee('modal-dialog-scrollable', false)
            ->assertSee('Requests waiting for review')->assertSee('data-attention-panel', false)->getContent();
        $this->assertMatchesRegularExpression('/data-bs-dismiss="modal"[^>]*>.*?Remind me later/s', $html);
    }

    // 5. Profile

    public function test_resident_profile_shows_header_and_independent_sections(): void
    {
        $resident = $this->structuredResident();
        $this->actingAs($resident)->get(route('resident.profile.edit'))->assertOk()
            ->assertSee('Maria Synthetic')->assertSee($resident->email)->assertSee('09171234567')
            ->assertSee('Change photo')->assertSee('Resident')->assertSee(ResidencyStatus::Approved->label())
            ->assertSee('data-profile-section="personal"', false)->assertSee('data-profile-section="address"', false)
            ->assertSee('data-profile-section="contact"', false)->assertSee('Save personal information')
            ->assertSee('Save address')->assertSee('Save contact number')->assertSee('Email address')
            ->assertSee('Demographic information')->assertSee('data-residency-reset-note', false);
    }

    public function test_saving_only_the_contact_section_keeps_residency_and_notifies_admins(): void
    {
        $resident = $this->structuredResident();
        $html = $this->actingAs($resident)->get(route('resident.profile.edit'))->getContent();
        $payload = $this->sectionPayload($html, 'contact');
        $this->assertArrayNotHasKey('first_name', $payload);
        $this->assertArrayNotHasKey('birthdate', $payload);

        $this->put(route('resident.profile.update'), ['contact_number' => '09181234567'] + $payload)
            ->assertRedirect(route('resident.profile.edit'))->assertSessionHasNoErrors()->assertSessionHas('status');
        $resident->refresh();
        $this->assertSame('09181234567', $resident->contact_number);
        $this->assertSame('Maria Synthetic', $resident->name);
        $this->assertSame('Coastal Road', $resident->profile->address_street);
        $this->assertSame(ResidencyStatus::Approved, $resident->residency_status);
        $this->assertSame(1, $this->admin->notifications()->where('type', AccountNotifications::ADMIN_CONTACT_UPDATED)->count());
        $this->assertSame(0, $resident->notifications()->count());
    }

    public function test_stale_section_cannot_overwrite_a_newer_contact(): void
    {
        $resident = $this->structuredResident();
        $html = $this->actingAs($resident)->get(route('resident.profile.edit'))->getContent();
        $payload = $this->sectionPayload($html, 'contact');
        $this->put(route('resident.profile.update'), ['contact_number' => '09181234567'] + $payload)->assertSessionHasNoErrors();
        $this->put(route('resident.profile.update'), $payload)->assertSessionHasErrors('profile');
        $this->assertSame('09181234567', $resident->fresh()->contact_number);
    }

    public function test_saving_an_unchanged_section_does_not_reset_residency(): void
    {
        $resident = $this->structuredResident();
        $html = $this->actingAs($resident)->get(route('resident.profile.edit'))->getContent();
        foreach (['personal', 'address', 'contact'] as $section) {
            $this->put(route('resident.profile.update'), $this->sectionPayload($html, $section))->assertSessionHasNoErrors();
        }
        $this->assertSame(ResidencyStatus::Approved, $resident->fresh()->residency_status);
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_address_section_change_uses_the_same_rules_and_review(): void
    {
        $resident = $this->structuredResident();
        $html = $this->actingAs($resident)->get(route('resident.profile.edit'))->getContent();
        $payload = $this->sectionPayload($html, 'address');

        $this->put(route('resident.profile.update'), ['address_street' => ''] + $payload)->assertSessionHasErrors('address_street');
        $this->get(route('resident.profile.edit'))->assertSee('Your profile was not saved.')->assertSee('id="address_street-error"', false);

        $this->put(route('resident.profile.update'), ['address_street' => 'Hillside Lane'] + $payload)->assertSessionHasNoErrors();
        $resident->refresh();
        $this->assertSame('Hillside Lane', $resident->profile->address_street);
        $this->assertSame('Maria Synthetic', $resident->name);
        $this->assertSame(ResidencyStatus::Pending, $resident->residency_status);
    }

    public function test_admin_sections_save_independently(): void
    {
        $this->admin->forceFill(['contact_number' => '09170000000', 'address' => 'Office address'])->save();
        $html = $this->actingAs($this->admin)->get(route('admin.profile.edit'))->assertOk()
            ->assertSee('Admin')->assertDontSee('Demographic information')->getContent();

        $this->put(route('admin.profile.update'), ['contact_number' => '09181234567'] + $this->sectionPayload($html, 'contact'))
            ->assertSessionHasNoErrors();
        $this->admin->refresh();
        $this->assertSame('09181234567', $this->admin->contact_number);
        $this->assertSame('Office Admin', $this->admin->name);
        $this->assertSame('Office address', $this->admin->address);

        $this->put(route('admin.profile.update'), ['name' => ''] + $this->sectionPayload($html, 'personal'))->assertSessionHasErrors('name');
        $this->assertSame('Office Admin', $this->admin->fresh()->name);
    }

    public function test_photo_upload_notifies_admins_and_removal_goes_through_the_confirm_dialog(): void
    {
        $resident = $this->structuredResident();
        $this->actingAs($resident)->post(route('resident.profile.picture.update'), ['profile_picture' => UploadedFile::fake()->image('me.png', 120, 120)])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, $this->admin->notifications()->where('type', AccountNotifications::ADMIN_PHOTO_UPDATED)->count());

        // actingAs keeps one in-memory user across requests; reload it as a new request would.
        $this->actingAs($resident->fresh())->get(route('resident.profile.edit'))->assertOk()->assertSee('Your current profile picture')
            ->assertSee('data-confirm="Remove your profile picture?"', false)->assertSee('data-confirm-action="Remove picture"', false)
            ->assertSee('data-profile-preview', false);
        $this->delete(route('resident.profile.picture.destroy'))->assertRedirect(route('resident.profile.edit'));
        $this->assertNull($resident->fresh()->profile_picture);
        $this->actingAs($resident->fresh())->get(route('resident.profile.edit'))->assertSee('Default avatar')->assertDontSee('data-confirm="Remove your profile picture?"', false);
    }

    // 6. Settings

    public function test_settings_theme_saves_and_admin_sees_officials_and_system_controls(): void
    {
        $resident = $this->resident();
        $this->actingAs($resident)->get(route('resident.settings.edit'))->assertOk()
            ->assertSee('Appearance')->assertSee('Saved appearance: Light.')->assertDontSee('Barangay officials')->assertDontSee('System controls');
        $this->put(route('resident.settings.update'), ['theme_preference' => 'dark'])
            ->assertRedirect(route('resident.settings.edit'))->assertSessionHas('status', 'Your appearance preference has been saved.');
        $this->assertSame('dark', $resident->fresh()->theme_preference);
        $this->get(route('resident.settings.edit'))->assertSee('Saved appearance: Dark.')->assertSee('data-bs-theme="dark"', false);
        $this->put(route('resident.settings.update'), ['theme_preference' => 'system'])->assertSessionHasErrors('theme_preference');

        $this->actingAs($this->admin)->get(route('admin.settings.edit'))->assertOk()
            ->assertSee('Barangay officials')->assertSee('Save officials')->assertSee('System controls');
    }

    // 7. Titles match the labels that open the pages

    public function test_page_titles_match_their_menu_labels(): void
    {
        foreach ([$this->resident(), $this->admin] as $user) {
            $role = $user->role->value;
            $this->actingAs($user);
            $this->get(route($role.'.notifications.index'))->assertViewHas('pageTitle', 'Notifications')->assertSee('View all notifications');
            $profile = $this->get(route($role.'.profile.edit'))->assertViewHas('pageTitle', 'Profile / Account Settings')->getContent();
            $this->assertMatchesRegularExpression('#>\s*Profile / Account Settings\s*</a>#', $profile);
            $settings = $this->get(route($role.'.settings.edit'))->assertViewHas('pageTitle', 'Settings')->getContent();
            $this->assertMatchesRegularExpression('#>\s*Settings\s*</a>#', $settings);
        }
    }
}
