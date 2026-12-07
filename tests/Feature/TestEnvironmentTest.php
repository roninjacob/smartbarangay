<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Prompt 06B-3b: phpunit.xml must win over variables already set in the shell. With APP_ENV=local in the
 * shell, the CSRF check stayed on and every POST in the suite answered 419 instead of its real result.
 */
class TestEnvironmentTest extends TestCase
{
    public function test_the_suite_runs_in_the_testing_environment_even_when_the_shell_sets_another(): void
    {
        $this->assertSame('testing', $this->app->environment());
        $this->assertTrue($this->app->runningUnitTests());
        $this->assertSame('testing', $_SERVER['APP_ENV'] ?? null);
    }

    public function test_tests_never_use_the_real_database_or_real_drivers(): void
    {
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame('array', config('session.driver'));
        $this->assertSame('array', config('cache.default'));
        $this->assertSame('array', config('mail.default'));
        $this->assertSame('sync', config('queue.default'));
    }

    public function test_a_form_post_without_a_token_is_not_rejected_as_an_expired_page(): void
    {
        // The CSRF middleware itself skips only in the testing environment; the CSRF tests turn it back on.
        $this->post('/login', [])->assertSessionHasErrors('email')->assertStatus(302);
    }
}
