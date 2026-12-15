<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Http\Middleware\SignOutWhenIdle;
use App\Models\AuditLog;
use App\Models\IotDevice;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Prompt 08C: admin rescue commands, unverified-account cleanup, idle sign-out and the sign-in limit per IP address. */
class AccountSecurityTest extends TestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'database', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        Storage::fake('local');
        $this->travelTo(now()->startOfSecond());
        $this->admin = $this->admin('admin@example.test', 'First Admin');
    }

    private function admin(string $email, string $name = 'Other Admin', array $extra = []): User
    {
        return User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'email' => $email, 'name' => $name, ...$extra]);
    }

    private function storedSession(User $user): void
    {
        DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    }

    private function reset(string $email, string $password = 'Fresh-Pass-2026', ?string $again = null)
    {
        return $this->artisan('smartbarangay:admin-password', ['email' => $email])
            ->expectsQuestion('New password', $password)->expectsQuestion('Type it again', $again ?? $password);
    }

    // Admin password -----------------------------------------------------------------------------------------------

    public function test_admin_password_command_sets_the_password_and_ends_every_session(): void
    {
        $this->storedSession($this->admin);
        $this->storedSession($other = $this->admin('other@example.test'));
        $token = $this->admin->fresh()->remember_token;
        $this->reset(' ADMIN@example.test ')->expectsOutputToContain('signed out everywhere')->assertSuccessful();

        $this->assertTrue(Hash::check('Fresh-Pass-2026', $this->admin->fresh()->password));
        $this->assertNotSame($token, $this->admin->fresh()->remember_token);
        $this->assertSame([$other->id], DB::table('sessions')->pluck('user_id')->map(fn ($id) => (int) $id)->all());
        $log = AuditLog::where('action', 'admin_password_reset')->sole();
        $this->assertSame([null, $this->admin->id, 'security'], [$log->user_id, (int) $log->target_id, $log->category->value ?? $log->category]);
        $this->assertStringNotContainsString('Fresh-Pass-2026', json_encode($log->getAttributes()));
        $this->actingAs($other)->get(route('admin.activity-log.index'))->assertSee('Admin password reset')->assertSee('System (SSH)')->assertSee('First Admin');
    }

    public function test_admin_password_command_refuses_other_accounts_and_weak_passwords(): void
    {
        User::factory()->create(['email' => 'resident@example.test']);
        $this->admin('off@example.test', extra: ['is_active' => false]);
        $this->admin('new@example.test', extra: ['email_verified_at' => null]);
        foreach (['resident@example.test' => 'belongs to a resident', 'nobody@example.test' => 'No account uses this email',
            'off@example.test' => 'deactivated', 'new@example.test' => 'not verified'] as $email => $message) {
            $this->artisan('smartbarangay:admin-password', ['email' => $email])->expectsOutputToContain($message)->assertFailed();
        }
        $before = $this->admin->fresh()->password;
        foreach ([['short1', null], ['onlyletters', null], [str_repeat('a1', 37), null], ['Fresh-Pass-2026', 'Different-2026']] as [$password, $again]) {
            $this->reset('admin@example.test', $password, $again)->expectsOutputToContain('Nothing was changed')->assertFailed();
        }
        $this->artisan('smartbarangay:admin-password', ['email' => 'admin@example.test', '--no-interaction' => true])->assertFailed();
        $this->assertSame($before, $this->admin->fresh()->password);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->assertFalse(Artisan::all()['smartbarangay:admin-password']->getDefinition()->hasOption('password'));
    }

    // Admin status -------------------------------------------------------------------------------------------------

    private function changeStatus(string $email, string $option, bool $confirm = true)
    {
        return $this->artisan('smartbarangay:admin-status', ['email' => $email, $option => true])
            ->expectsConfirmation($option === '--activate' ? 'Let this admin sign in again?' : 'Deactivate this admin and sign them out everywhere?', $confirm ? 'yes' : 'no');
    }

    public function test_admin_can_be_deactivated_and_reactivated_but_never_the_last_one(): void
    {
        $this->changeStatus('admin@example.test', '--deactivate')->expectsOutputToContain('last active, verified admin')->assertFailed();
        $this->admin('new@example.test', extra: ['email_verified_at' => null]);
        $this->changeStatus('admin@example.test', '--deactivate')->expectsOutputToContain('last active, verified admin')->assertFailed();

        $other = $this->admin('other@example.test');
        $this->storedSession($other);
        $this->changeStatus('other@example.test', '--deactivate', false)->expectsOutputToContain('Nothing was changed')->assertSuccessful();
        $this->assertTrue($other->fresh()->is_active);
        $this->changeStatus('other@example.test', '--deactivate')->assertSuccessful();
        $this->assertFalse($other->fresh()->is_active);
        $this->assertDatabaseCount('sessions', 0);
        $this->changeStatus('other@example.test', '--deactivate')->expectsOutputToContain('already deactivated')->assertFailed();
        $this->changeStatus('other@example.test', '--activate')->assertSuccessful();
        $this->assertTrue($other->fresh()->is_active);
        $this->assertSame(['admin_deactivated', 'admin_activated'], AuditLog::orderBy('id')->pluck('action')->all());
    }

    public function test_admin_status_needs_one_option_and_an_admin(): void
    {
        User::factory()->create(['email' => 'resident@example.test']);
        $this->artisan('smartbarangay:admin-status', ['email' => 'admin@example.test'])->assertFailed();
        $this->artisan('smartbarangay:admin-status', ['email' => 'admin@example.test', '--activate' => true, '--deactivate' => true])->assertFailed();
        $this->artisan('smartbarangay:admin-status', ['email' => 'resident@example.test', '--deactivate' => true])->assertFailed();
        $this->assertDatabaseCount('audit_logs', 0);
    }

    // Cleanup and Privacy Notice -------------------------------------------------------------------------------------

    public function test_cleanup_removes_the_photo_and_writes_one_summary_row(): void
    {
        $users = User::factory()->count(2)->create(['created_at' => now()->subDays(8), 'email_verified_at' => null]);
        $path = 'profile-pictures/'.$users[0]->id.'/'.str_repeat('a', 40).'.jpg';
        Storage::disk('local')->put($path, 'photo');
        $users[0]->forceFill(['profile_picture' => $path])->save();

        $this->artisan('smartbarangay:cleanup-unverified-users', ['--dry-run' => true])->assertSuccessful();
        Storage::disk('local')->assertExists($path);
        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseCount('audit_logs', 0);

        $this->artisan('smartbarangay:cleanup-unverified-users', ['--execute' => true])->assertSuccessful();
        Storage::disk('local')->assertMissing($path);
        $this->assertDatabaseCount('users', 1);
        $log = AuditLog::sole();
        $this->assertSame(['unverified_accounts_removed', null, null, ['removed' => 2, 'kept' => 0]], [$log->action, $log->user_id, $log->target_id, $log->new_values]);
        $this->actingAs($this->admin)->get(route('admin.activity-log.index'))->assertSee('Daily cleanup removed 2 accounts with an unverified email.');
    }

    public function test_privacy_notice_states_the_real_rules_and_the_draft_label_can_be_removed(): void
    {
        $page = $this->get(route('privacy'))->assertOk()->assertSee('data-privacy-draft', false);
        foreach (['civil status, occupation', 'on-site payments', 'internet (IP) address', 'Where it is kept', 'within 7 days is deleted automatically',
            'cannot be edited or deleted', 'after 30 minutes', 'Your rights', 'Contact',
            'Messages are stored as an official record', 'They cannot be edited or deleted', 'Only you and authorized Barangay Calayo administrators can read them',
            'kept for as long as the request or resident record', 'Emails we send', 'Always sent:', 'account deactivated or active again', 'Optional:', 'under Email preferences'] as $text) {
            $page->assertSee($text);
        }
        config(['accounts.privacy_notice_draft' => false]);
        $this->get(route('privacy'))->assertOk()->assertDontSee('data-privacy-draft', false)->assertDontSee('Draft');
    }

    // Idle sign-out ------------------------------------------------------------------------------------------------

    private function idleRows(): int
    {
        return AuditLog::where('action', 'signed_out_idle')->count();
    }

    public function test_idle_session_is_signed_out_with_a_notice_and_one_activity_row(): void
    {
        $this->actingAs($this->admin)->get(route('admin.home'))->assertOk()->assertSee('data-idle-dialog', false);
        $this->travel(29)->minutes();
        $this->get(route('admin.reservations.index'))->assertOk();
        $this->travel(29)->minutes();
        $this->get(route('admin.home'))->assertOk();
        $this->travel(30)->minutes();
        $this->get(route('admin.home'))->assertRedirect(route('login', ['signed_out' => 'idle']));
        $this->assertGuest();
        $this->get(route('login', ['signed_out' => 'idle']))->assertOk()->assertSee('You were signed out after 30 minutes of inactivity.');
        $this->get(route('login'))->assertDontSee('inactivity');
        $this->assertSame(1, $this->idleRows());
        $this->assertSame(0, AuditLog::where('action', 'logout')->count());
    }

    public function test_background_requests_never_extend_the_session_and_answer_with_json(): void
    {
        $this->actingAs($this->admin)->get(route('admin.home'))->assertOk();
        foreach (range(1, 2) as $i) {
            $this->travel(14)->minutes();
            $this->getJson(route('admin.notifications.summary'))->assertOk();
            $this->getJson(route('session.activity'))->assertOk()->assertJson(['seconds_left' => (30 - $i * 14) * 60]);
        }
        $this->travel(2)->minutes();
        // Without an Accept header too: a background request is never answered with a page.
        $this->get(route('admin.notifications.summary'))->assertStatus(401)->assertJson(['error' => 'signed_out_idle', 'message' => SignOutWhenIdle::message()]);
        $this->assertGuest();
        $this->getJson(route('admin.notifications.summary'))->assertUnauthorized();
        $this->assertSame(1, $this->idleRows());
    }

    public function test_stay_signed_in_search_typing_and_posts_count_as_activity(): void
    {
        $this->actingAs($this->admin)->get(route('admin.home'))->assertOk();
        foreach ([fn () => $this->postJson(route('session.activity.extend'))->assertOk()->assertJson(['seconds_left' => 1800]),
            fn () => $this->getJson(route('admin.search.suggest', ['q' => 'clear']))->assertOk(),
            fn () => $this->post(route('admin.sitios.store'), [])->assertRedirect()] as $request) {
            $this->travel(28)->minutes();
            $request();
        }
        $this->travel(28)->minutes();
        $this->get(route('admin.home'))->assertOk();
        $this->assertSame(0, $this->idleRows());
    }

    public function test_json_request_and_resident_are_signed_out_too_and_guests_are_not_affected(): void
    {
        $resident = User::factory()->residencyApproved()->create(['is_active' => true])->fresh();
        $this->actingAs($resident)->get(route('resident.home'))->assertOk()->assertSee('data-idle-dialog', false);
        $this->travel(31)->minutes();
        $this->postJson(route('session.activity.extend'))->assertStatus(401)->assertJson(['error' => 'signed_out_idle']);
        $this->getJson(route('session.activity'))->assertUnauthorized();
        $this->get(route('home'))->assertOk()->assertDontSee('data-idle-dialog', false);
    }

    public function test_active_scanner_keeps_the_admin_signed_in_until_the_lease_ends(): void
    {
        config(['iot.enabled' => true]);
        $device = new IotDevice;
        $device->forceFill(['id' => (string) Str::uuid(), 'name' => 'Synthetic scanner', 'credential' => str_repeat('ab', 32), 'credential_version' => 1])->save();
        $this->post(route('login.store'), ['email' => 'admin@example.test', 'password' => 'password'])->assertRedirect();
        // The lease belongs to one browser session, so every request must carry the same cookie.
        $this->withCookie(config('session.cookie'), session()->getId())->withCredentials();
        $this->get(route('admin.qr-verification.index'))->assertOk();
        $connect = fn () => $this->postJson(route('admin.iot-scanner.connect'), ['device_id' => $device->id, 'preview' => true])->assertOk();
        $connect();
        // The scanner page polls all the time; here one poll every ten seconds for 45 minutes.
        for ($second = 0; $second < 45 * 60; $second += 10) {
            $this->travel(10)->seconds();
            $response = $this->postJson(route('admin.iot-scanner.poll'), []);
            if ($response->status() === 409 || $response->json('state') !== 'connected') {
                $connect();
            }
            $this->app['auth']->forgetGuards();
        }
        $this->get(route('admin.home'))->assertOk();
        $this->postJson(route('admin.iot-scanner.disconnect'), [])->assertOk();
        $this->travel(30)->minutes();
        $this->get(route('admin.home'))->assertRedirect(route('login', ['signed_out' => 'idle']));
        $this->assertSame(1, $this->idleRows());
    }

    // Sign-in limit per IP address -----------------------------------------------------------------------------------

    private function attempt(string $email, string $ip, string $password = 'Wrong-pass-1')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])->post(route('login.store'), ['email' => $email, 'password' => $password]);
    }

    public function test_one_address_cannot_try_many_emails(): void
    {
        for ($i = 1; $i <= 30; $i++) {
            $this->attempt("user$i@example.test", '203.0.113.5')->assertRedirect();
        }
        foreach ([1, 2] as $try) {
            $blocked = $this->attempt('admin@example.test', '203.0.113.5', 'password')->assertStatus(429)
                ->assertSee('data-auth-notice', false)->assertSee('Try again in 10 minutes.');
            $this->assertSame('600', $blocked->headers->get('Retry-After'));
        }
        $this->assertGuest();
        $this->assertSame(1, AuditLog::where('action', 'login_throttled')->count());
        $this->postJson(route('login.store'), ['email' => 'a@example.test', 'password' => 'x'])->assertStatus(429)->assertJsonStructure(['message']);

        $this->attempt('admin@example.test', '203.0.113.6', 'password')->assertRedirect(route('admin.home'));
        $this->post(route('logout'));
        $this->travel(601)->seconds();
        $this->attempt('admin@example.test', '203.0.113.5', 'password')->assertRedirect(route('admin.home'));
    }

    public function test_normal_shared_address_use_is_not_blocked(): void
    {
        for ($i = 1; $i <= 12; $i++) {
            $this->attempt("typo$i@example.test", '203.0.113.7')->assertRedirect();
            $this->attempt('admin@example.test', '203.0.113.7')->assertRedirect();
            $this->attempt('admin@example.test', '203.0.113.7', 'password')->assertRedirect(route('admin.home'));
            $this->post(route('logout'));
        }
        $this->assertSame(0, AuditLog::where('action', 'login_throttled')->count());
    }
}
