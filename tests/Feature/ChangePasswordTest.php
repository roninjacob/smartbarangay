<?php

namespace Tests\Feature;

use App\Enums\ActivityCategory;
use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Prompt 06H: Change password on the Profile page for admins and residents. */
class ChangePasswordTest extends TestCase
{
    private const CURRENT = 'Current-pass-2026';

    private const NEW = 'Brand-new-pass-77';

    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'database.connections.sqlite.foreign_key_constraints' => true,
            'session.driver' => 'array', 'cache.default' => 'array', 'mail.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
    }

    private function user(UserRole $role = UserRole::Admin, array $attributes = []): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true, 'email_verified_at' => now(),
            'password' => self::CURRENT, 'name' => 'Pat Santos', ...$attributes]);
    }

    private function change(User $user, array $data, string $role = 'admin')
    {
        return $this->actingAs($user)->from(route($role.'.profile.edit'))
            ->put(route($role.'.profile.password.update'), $data);
    }

    public static function roles(): array
    {
        return [['admin', UserRole::Admin], ['resident', UserRole::Resident]];
    }

    #[DataProvider('roles')]
    public function test_profile_shows_the_change_password_card_with_toggles_and_rules(string $prefix, UserRole $role): void
    {
        $this->actingAs($this->user($role))->get(route($prefix.'.profile.edit'))->assertOk()
            ->assertSee('Change password')->assertSee('action="'.route($prefix.'.profile.password.update').'"', false)
            ->assertSee('data-password-toggle="pw-current_password"', false)->assertSee('data-password-toggle="pw-password"', false)
            ->assertSee('data-password-toggle="pw-password_confirmation"', false)
            ->assertSee('autocomplete="current-password"', false)->assertSee('At least 8 characters')->assertSee('Different from your current password');
    }

    #[DataProvider('roles')]
    public function test_success_changes_password_rotates_remember_token_and_records_activity(string $prefix, UserRole $role): void
    {
        $user = $this->user($role);
        $user->forceFill(['remember_token' => 'old-remember-token'])->save();

        $this->change($user, ['current_password' => self::CURRENT, 'password' => self::NEW, 'password_confirmation' => self::NEW], $prefix)
            ->assertRedirect(route($prefix.'.profile.edit').'#password-heading')->assertSessionHas('status')->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue(Hash::check(self::NEW, $user->password));
        $this->assertNotSame('old-remember-token', $user->remember_token);
        $this->assertSame(auth()->guard('web')->hashPasswordForCookie($user->password), session('password_hash_web'), 'This browser stays signed in.');
        $this->get(route($prefix.'.profile.edit'))->assertOk()->assertSee('Password changed. You were signed out on your other devices.');

        $log = AuditLog::sole();
        $this->assertSame(['password_changed', ActivityCategory::Security->value, $user->id, $user->id],
            [$log->action, $log->category, $log->user_id, $log->target_id]);
        $this->assertSame('127.0.0.1', $log->ip_address);
        $raw = json_encode($log->getAttributes());
        foreach ([self::CURRENT, self::NEW, $user->password, 'old-remember-token', $user->remember_token] as $secret) {
            $this->assertStringNotContainsString($secret, $raw);
        }
    }

    public function test_other_sessions_are_signed_out_after_a_change(): void
    {
        $user = $this->user();
        $oldHash = $user->password;
        // Control: a second browser that signed in with the old password works before the change.
        $this->actingAs($user)->withSession(['password_hash_web' => $oldHash])->get(route('admin.profile.edit'))->assertOk();
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->change($user, ['current_password' => self::CURRENT, 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertSessionHasNoErrors();

        // A second browser still carries the hash stored when it signed in.
        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->actingAs($user->fresh())->withSession(['password_hash_web' => $oldHash])
            ->get(route('admin.profile.edit'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public static function invalidChanges(): array
    {
        return [
            'wrong current password' => [['current_password' => 'Not-my-pass-1', 'password' => self::NEW, 'password_confirmation' => self::NEW], 'current_password', 'Your current password is not correct.'],
            'too short' => [['current_password' => self::CURRENT, 'password' => 'abc12', 'password_confirmation' => 'abc12'], 'password', null],
            'no number' => [['current_password' => self::CURRENT, 'password' => 'only-letters-here', 'password_confirmation' => 'only-letters-here'], 'password', null],
            'no letter' => [['current_password' => self::CURRENT, 'password' => '1234567890', 'password_confirmation' => '1234567890'], 'password', null],
            'same as current' => [['current_password' => self::CURRENT, 'password' => self::CURRENT, 'password_confirmation' => self::CURRENT], 'password', 'Choose a new password that is different from your current one.'],
            'confirmation differs' => [['current_password' => self::CURRENT, 'password' => self::NEW, 'password_confirmation' => self::NEW.'x'], 'password', 'The new passwords do not match.'],
            'missing fields' => [[], 'current_password', null],
        ];
    }

    #[DataProvider('invalidChanges')]
    public function test_invalid_changes_keep_the_password_and_record_nothing(array $data, string $field, ?string $message): void
    {
        $user = $this->user();
        $this->change($user, $data)->assertRedirect(route('admin.profile.edit'))->assertSessionHasErrors($field, null, 'passwordChange');
        if ($message) {
            $this->assertSame($message, session('errors')->getBag('passwordChange')->first($field));
        }
        $this->assertTrue(Hash::check(self::CURRENT, $user->fresh()->password));
        $this->assertSame(0, AuditLog::count());
        $this->assertSame([], array_intersect(array_keys(session()->getOldInput()), ['current_password', 'password', 'password_confirmation']));
        $this->get(route('admin.profile.edit'))->assertSee('id="pw-'.$field.'-error"', false)->assertSee('aria-invalid="true"', false);
    }

    public function test_changes_are_throttled_per_user(): void
    {
        $user = $this->user();
        for ($i = 0; $i < 5; $i++) {
            $this->change($user, ['current_password' => 'Wrong-pass-1', 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertRedirect();
        }
        $this->change($user, ['current_password' => self::CURRENT, 'password' => self::NEW, 'password_confirmation' => self::NEW])->assertTooManyRequests();
        $this->assertTrue(Hash::check(self::CURRENT, $user->fresh()->password));
    }

    public function test_access_rules(): void
    {
        $payload = ['current_password' => self::CURRENT, 'password' => self::NEW, 'password_confirmation' => self::NEW];
        $this->put(route('admin.profile.password.update'), $payload)->assertRedirect(route('login'));
        $this->put(route('resident.profile.password.update'), $payload)->assertRedirect(route('login'));

        $resident = $this->user(UserRole::Resident);
        $this->actingAs($resident)->put(route('admin.profile.password.update'), $payload)->assertForbidden();
        $this->flushSession(); // a new browser, not the resident's session
        $admin = $this->user(UserRole::Admin, ['email' => 'second-admin@example.test']);
        $this->actingAs($admin)->put(route('resident.profile.password.update'), $payload)->assertForbidden();

        $this->flushSession();
        $inactive = $this->user(UserRole::Admin, ['email' => 'inactive@example.test', 'is_active' => false]);
        $this->actingAs($inactive)->put(route('admin.profile.password.update'), $payload)->assertRedirect(route('login'));
        $this->flushSession();
        $unverified = $this->user(UserRole::Admin, ['email' => 'unverified@example.test', 'email_verified_at' => null]);
        $this->actingAs($unverified)->put(route('admin.profile.password.update'), $payload)->assertRedirect(route('verification.notice'));

        foreach ([$inactive, $unverified] as $blocked) {
            $this->assertTrue(Hash::check(self::CURRENT, $blocked->fresh()->password));
        }
        $this->get(route('admin.profile.password.update'))->assertStatus(405);
    }
}
