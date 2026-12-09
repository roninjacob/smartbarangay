<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Prompt 06H: the Activity log stores the visitor's real IP only when a configured proxy forwarded it. */
class TrustedProxyActivityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null, 'session.driver' => 'array', 'cache.default' => 'array']);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--database' => 'sqlite', '--force' => true]);
        $this->withoutVite();
        User::factory()->create(['email' => 'pat@example.test', 'password' => 'Right-pass-1', 'is_active' => true, 'email_verified_at' => now()]);
    }

    private function failedSignIn(string $remoteAddress, ?string $forwardedFor): string
    {
        $headers = $forwardedFor === null ? [] : ['X-Forwarded-For' => $forwardedFor];
        $this->withServerVariables(['REMOTE_ADDR' => $remoteAddress])->withHeaders($headers)
            ->post(route('login.store'), ['email' => 'pat@example.test', 'password' => 'Wrong-pass-1'])->assertRedirect();

        return AuditLog::where('action', 'login_failed')->latest('id')->value('ip_address');
    }

    public function test_by_default_no_proxy_is_trusted_and_a_spoofed_header_is_ignored(): void
    {
        config(['trustedproxy.proxies' => []]);
        $this->assertSame('192.0.2.50', $this->failedSignIn('192.0.2.50', '198.51.100.7'));
    }

    public function test_a_configured_proxy_forwards_the_real_visitor_ip(): void
    {
        config(['trustedproxy.proxies' => ['203.0.113.10']]);
        $this->assertSame('198.51.100.7', $this->failedSignIn('203.0.113.10', '198.51.100.7'));
    }

    public function test_cidr_ranges_work_and_untrusted_clients_still_cannot_spoof(): void
    {
        config(['trustedproxy.proxies' => ['203.0.113.0/24']]);
        $this->assertSame('198.51.100.8', $this->failedSignIn('203.0.113.77', '198.51.100.8'));
        // A visitor outside the proxy range who sends the header keeps their own address.
        $this->assertSame('192.0.2.99', $this->failedSignIn('192.0.2.99', '198.51.100.8'));
        // A visitor who adds a fake address in front of the real chain cannot hide behind it.
        $this->assertSame('198.51.100.9', $this->failedSignIn('203.0.113.77', '10.0.0.1, 198.51.100.9'));
    }

    public function test_without_a_forwarded_header_the_connection_address_is_used(): void
    {
        config(['trustedproxy.proxies' => ['203.0.113.10']]);
        $this->assertSame('203.0.113.10', $this->failedSignIn('203.0.113.10', null));
    }

    public function test_the_setting_accepts_only_valid_addresses(): void
    {
        $parse = function (string $value): array {
            putenv('TRUSTED_PROXIES='.$value);
            $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = $value;
            try {
                return require base_path('config/trustedproxy.php');
            } finally {
                putenv('TRUSTED_PROXIES');
                unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
            }
        };
        $this->assertSame([], $parse('')['proxies']);
        $this->assertSame(['203.0.113.10', '2001:db8::/32'], $parse(' 203.0.113.10 , *, not-an-ip, 2001:db8::/32 ')['proxies']);
    }
}
