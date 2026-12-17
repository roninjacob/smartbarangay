<?php

namespace Tests\Feature;

use App\Enums\ResidencyStatus;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

/** Prompt 06H: friendly error pages that need no database and no signed-in user. */
class ErrorPagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array',
            'app.debug' => false]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        Route::middleware('web')->group(function () {
            Route::get('/__error/{code}', fn (int $code) => abort($code, '', $code === 429 ? ['Retry-After' => 30] : ($code === 503 ? ['Retry-After' => 15] : [])));
            Route::get('/__error-crash', fn () => throw new RuntimeException('Secret database detail xyz'));
            Route::post('/__error-form', fn () => throw new TokenMismatchException('CSRF token mismatch.'));
        });
    }

    public static function pages(): array
    {
        return [
            [403, 'You can’t open this page'],
            [404, 'We can’t find that page'],
            [419, 'This page expired — refresh and try again'],
            [429, 'Too many attempts — wait a moment'],
            [500, 'Something went wrong on our side'],
            [503, 'SmartBarangay is being updated — back in a minute'],
            [405, 'This page can’t be opened that way'],
            [413, 'This page can’t be opened that way'],
            [502, 'SmartBarangay can’t answer right now'],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_status_renders_its_page_without_database_queries(int $code, string $heading): void
    {
        $queries = 0;
        DB::listen(function () use (&$queries) {
            $queries++;
        });
        $response = $this->get('/__error/'.$code)->assertStatus($code)
            ->assertSee($heading)->assertSee('Error '.$code)->assertSee('Go back')
            ->assertSee('<main id="main-content">', false)->assertSee('prefers-color-scheme: dark', false)
            ->assertSee('smartbarangay-account-theme', false)->assertSee(':root[data-bs-theme="dark"]', false)
            ->assertDontSee('fonts.googleapis', false)->assertDontSee('/build/assets/', false);
        $this->assertSame(0, $queries, 'Error pages never query the database.');
        if ($code === 503) {
            $response->assertSee('Try again in about 15 seconds.')->assertSee('>Try again</a>', false);
        } else {
            $response->assertSee('>Go to home</a>', false)->assertSee('href="'.route('home').'"', false);
        }
        if ($code === 429) {
            $response->assertSee('Try again in about 30 seconds.');
        }
    }

    public function test_500_and_503_render_while_the_database_is_down_and_hide_debug_details(): void
    {
        config(['database.connections.sqlite.database' => base_path('tests/no-such-folder/missing.sqlite')]);
        DB::purge('sqlite');

        $this->get('/__error-crash')->assertStatus(500)->assertSee('Something went wrong on our side')
            ->assertDontSee('Secret database detail')->assertDontSee('RuntimeException')->assertDontSee('Stack trace')
            ->assertDontSee(base_path(), false);
        $this->get('/__error/503')->assertStatus(503)->assertSee('being updated');
        $this->get('/no-such-page-06h')->assertNotFound()->assertSee('We can’t find that page');
    }

    public function test_signed_in_users_are_sent_to_their_dashboard(): void
    {
        $resident = User::factory()->create(['role' => UserRole::Resident, 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($resident)->get(route('admin.reservations.index'))->assertForbidden()
            ->assertSee('>Go to dashboard</a>', false)->assertSee('href="'.route($resident->entryRouteName()).'"', false);

        $admin = User::factory()->create(['role' => UserRole::Admin, 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($admin)->get(route('admin.reservations.show', 999999))->assertNotFound()
            ->assertSee('We can’t find that page')->assertSee('href="'.route($admin->entryRouteName()).'"', false);
    }

    public function test_residency_block_keeps_its_own_message_and_action(): void
    {
        Route::middleware('web')->get('/__error-residency', fn () => abort(403, ResidencyStatus::BLOCKED_MESSAGE));
        $resident = User::factory()->create(['role' => UserRole::Resident, 'is_active' => true, 'email_verified_at' => now()]);
        $this->actingAs($resident)->get('/__error-residency')->assertForbidden()->assertSee('Residency approval needed')
            ->assertSee(ResidencyStatus::BLOCKED_MESSAGE)->assertSee('href="'.route('resident.profile.edit').'"', false);
    }

    public function test_an_expired_form_goes_back_with_the_typed_input_but_never_passwords(): void
    {
        $from = url('/__error/404');
        $this->withHeader('Referer', $from)->post('/__error-form', ['purpose' => 'Scholarship', 'password' => 'Secret-pass-1', 'current_password' => 'Old-pass-1'])
            ->assertRedirect($from)->assertSessionHas('session_expired')
            ->assertSessionHasInput('purpose', 'Scholarship');
        $this->assertSame([], array_intersect(array_keys(session()->getOldInput()), ['password', 'current_password', '_token']));
    }

    public function test_an_expired_form_without_a_same_site_referer_shows_the_419_page(): void
    {
        $this->post('/__error-form', ['purpose' => 'x'])->assertStatus(419)->assertSee('This page expired');
        $this->withHeader('Referer', 'https://attacker.invalid/form')->post('/__error-form', ['purpose' => 'x'])->assertStatus(419);
        $this->postJson('/__error-form')->assertStatus(419)->assertJsonMissing(['purpose' => 'x']);
    }
}
