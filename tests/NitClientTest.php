<?php

namespace Lc\Nit\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Lc\Nit\Facades\Nit;
use Lc\Nit\NitClient;
use Lc\Nit\NitException;
use Lc\Nit\NitServiceProvider;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class NitClientTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [NitServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['nitgt.url' => 'https://nit.example.org/', 'nitgt.token' => 'first']);
        Http::preventStrayRequests();
    }

    public function test_facade_and_immutable_tenant_tokens(): void
    {
        Http::fake(['https://nit.example.org/api/v1/nit/lookup' => Http::response([
            'success' => true,
            'data' => ['nit' => '6K', 'name' => 'Ejemplo, S.A.', 'verified_at' => '2026-01-01T12:30:00Z'],
        ])]);
        $client = app(NitClient::class);
        $result = $client->withToken('second')->lookup('6-k');
        $this->assertSame('6K', $result->nit);
        $this->assertSame('Ejemplo, S.A.', $result->name);
        $this->assertSame('2026-01-01T12:30:00Z', $result->verifiedAt);
        $client->lookup('6K');
        config(['nitgt.token' => 'third']);
        Nit::lookup('6K');
        $this->assertSame(['Bearer second', 'Bearer first', 'Bearer third'], Http::recorded()->map(fn ($pair) => $pair[0]->header('Authorization')[0])->all());
        Http::assertSent(fn (Request $r) => $r->method() === 'POST' && $r->data() === ['nit' => '6K']);
    }

    public function test_lookup_sends_the_configured_production_key_unchanged(): void
    {
        $key = 'nitgt_live_'.str_repeat('Ab12', 16);
        config(['nitgt.token' => $key]);
        Http::fake(['https://nit.example.org/api/v1/nit/lookup' => Http::response([
            'success' => true,
            'data' => ['nit' => '19', 'name' => 'Ejemplo', 'verified_at' => '2026-01-01T12:30:00Z'],
        ])]);

        $result = Nit::lookup('19');

        $this->assertSame('Ejemplo', $result->name);
        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer '.$key));
    }

    public function test_local_validation_and_cf_never_leave_the_app(): void
    {
        Http::fake();
        $this->assertSame('6K', Nit::normalize(' 6-k '));
        $this->assertTrue(Nit::isValid('6-k'));
        $this->assertTrue(Nit::isValid('19'));
        $this->assertFalse(Nit::isValid('CF'));
        $this->assertFalse(Nit::isValid('18'));
        $this->assertSame('Consumidor Final', Nit::lookup('C/F')->name);
        try {
            Nit::lookup('18');
            $this->fail();
        } catch (NitException $e) {
            $this->assertSame('invalid_format', $e->reason);
            $this->assertNull($e->status);
        }
        Http::assertNothingSent();
    }

    public static function errorCases(): array
    {
        return [
            [401, [], 'unauthenticated'],
            [403, [], 'forbidden'],
            [422, ['code' => 'invalid_nit'], 'invalid_nit'],
            [429, [], 'rate_limited'],
            [503, ['code' => 'provider_unavailable'], 'provider_unavailable'],
            [500, [], 'unavailable'],
            [302, [], 'unexpected_response'],
            [200, ['success' => true, 'data' => ['nit' => '27', 'name' => 'Wrong', 'verified_at' => '2026-01-01T12:30:00Z']], 'unexpected_response'],
            [200, ['success' => true, 'data' => ['nit' => '19', 'name' => '']], 'unexpected_response'],
            [200, '<html>not json</html>', 'unexpected_response'],
        ];
    }

    #[DataProvider('errorCases')]
    public function test_failure_reasons_do_not_expose_tokens_or_trigger_retries(int $status, string|array $body, string $reason): void
    {
        Http::fake(['*' => Http::response($body, $status, $status === 429 ? ['Retry-After' => '45'] : [])]);
        try {
            Nit::lookup('19');
            $this->fail();
        } catch (NitException $e) {
            $this->assertSame($status, $e->status);
            $this->assertSame($reason, $e->reason);
            $this->assertSame($status === 429 ? 45 : null, $e->retryAfter);
            $this->assertStringNotContainsString('first', $e->getMessage());
        }
        Http::assertSentCount(1);
    }

    public function test_network_failure_is_distinct_from_an_invalid_nit(): void
    {
        Http::fake(['*' => Http::failedConnection()]);
        try {
            Nit::lookup('19');
            $this->fail();
        } catch (NitException $e) {
            $this->assertSame('unavailable', $e->reason);
            $this->assertNull($e->status);
        }
    }

    public function test_missing_token_and_insecure_hosts_are_rejected_locally(): void
    {
        Http::fake();
        foreach ([['http://example.org', 'first'], ['http://localhost.example.org', 'first'], ['https://example.org', '']] as [$url,$token]) {
            config(['nitgt.url' => $url, 'nitgt.token' => $token]);
            try {
                Nit::lookup('19');
                $this->fail();
            } catch (NitException $e) {
                $this->assertSame('configuration', $e->reason);
            }
        }
        Http::assertNothingSent();
    }
}
