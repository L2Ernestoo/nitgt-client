<?php

namespace Lc\Nit\Tests;

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Lc\Nit\NitServiceProvider;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class InstallCommandTest extends TestCase
{
    private string $path;

    private const TOKEN = '15|fake-test-token';

    private const ENDPOINT = 'https://nit.macawsa.com/api/v1/token';

    private const OK = ['success' => true, 'data' => ['application' => 'tienda', 'environment' => 'test', 'expires_at' => null]];

    protected function getPackageProviders($app): array
    {
        return [NitServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $dir = sys_get_temp_dir().'/nitgt-'.bin2hex(random_bytes(8));
        mkdir($dir, 0700);
        $this->app->useEnvironmentPath($dir)->loadEnvironmentFrom('.env');
        $this->path = $this->app->environmentFilePath();
        file_put_contents($this->path, "APP_NAME=Demo\r\n# example\r\n");
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        if (is_file($this->path)) {
            unlink($this->path);
        }
        rmdir(dirname($this->path));
        parent::tearDown();
    }

    public function test_installs_only_after_authenticated_verification_without_lookup(): void
    {
        Http::fake([self::ENDPOINT => Http::response(self::OK)]);
        $this->artisan('nitgt:install')->expectsQuestion('Clave API de NitGT', self::TOKEN)->doesntExpectOutputToContain(self::TOKEN)->expectsOutputToContain('tienda · PRUEBAS')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => $r->method() === 'GET' && $r->url() === self::ENDPOINT && $r->hasHeader('Authorization', 'Bearer '.self::TOKEN));
        $this->assertSame("APP_NAME=Demo\r\n# example\r\nNITGT_URL=https://nit.macawsa.com\r\nNITGT_TOKEN=\"15|fake-test-token\"\r\nNITGT_TIMEOUT=12\r\n", file_get_contents($this->path));
        $this->assertSame(0600, fileperms($this->path) & 0777);
    }

    public function test_decline_preserves_existing_token_without_connecting(): void
    {
        $old = "NITGT_TOKEN=old\n";
        file_put_contents($this->path, $old);
        $this->artisan('nitgt:install')->expectsConfirmation('¿Reemplazar la URL y la clave de NitGT de este proyecto?', 'no')->assertFailed();
        $this->assertSame($old, file_get_contents($this->path));
        Http::assertNothingSent();
    }

    public function test_installs_a_production_key_without_a_numeric_id_and_keeps_it_private(): void
    {
        $key = 'nitgt_live_'.str_repeat('Ab12', 16);
        Http::fake([self::ENDPOINT => Http::response([
            'success' => true,
            'data' => ['application' => 'tienda', 'environment' => 'production', 'expires_at' => null],
        ])]);

        $this->artisan('nitgt:install')->expectsQuestion('Clave API de NitGT', $key)
            ->doesntExpectOutputToContain($key)->expectsOutputToContain('tienda · PRODUCCIÓN')->assertSuccessful();

        Http::assertSent(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer '.$key));
        $this->assertStringContainsString('NITGT_TOKEN="'.$key.'"', file_get_contents($this->path));
    }

    public function test_rotates_once_and_keeps_timeout_and_unrelated_values(): void
    {
        file_put_contents($this->path, "NITGT_TIMEOUT=21\nexport NITGT_TOKEN = \"old\"\nNITGT_URL=http://localhost\nOTHER=42");
        Http::fake([self::ENDPOINT => Http::response(self::OK)]);
        $this->artisan('nitgt:install --force')->expectsQuestion('Clave API de NitGT', self::TOKEN)->assertSuccessful();
        $this->assertSame("NITGT_TIMEOUT=21\nNITGT_TOKEN=\"15|fake-test-token\"\nNITGT_URL=https://nit.macawsa.com\nOTHER=42", file_get_contents($this->path));
    }

    public static function errors(): array
    {
        return [[401], [403], [429], [500], [302], [200], [0]];
    }

    #[DataProvider('errors')]
    public function test_rejects_failures_malformed_data_and_redirects_without_writing(int $status): void
    {
        $before = file_get_contents($this->path);
        Http::fake([self::ENDPOINT => $status ? Http::response(['success' => true], $status, ['Location' => 'https://example.invalid']) : Http::failedConnection()]);
        $this->artisan('nitgt:install')->expectsQuestion('Clave API de NitGT', self::TOKEN)->doesntExpectOutputToContain(self::TOKEN)->assertFailed();
        Http::assertNotSent(fn (Request $r) => $r->url() !== self::ENDPOINT);
        $this->assertSame($before, file_get_contents($this->path));
    }

    public function test_rejects_injected_lines_and_missing_or_duplicate_settings(): void
    {
        $this->artisan('nitgt:install')->expectsQuestion('Clave API de NitGT', "foo\nEXTRA=x")->assertFailed();
        $this->artisan('nitgt:install --no-interaction')->assertFailed();
        Http::assertNothingSent();
        Http::fake([self::ENDPOINT => Http::response(self::OK)]);
        $original = "NITGT_TOKEN=old\nNITGT_TOKEN=other\n";
        file_put_contents($this->path, $original);
        $this->artisan('nitgt:install --force')->expectsQuestion('Clave API de NitGT', self::TOKEN)->assertFailed();
        $this->assertSame($original, file_get_contents($this->path));
        unlink($this->path);
        $this->artisan('nitgt:install')->assertFailed();
        $this->assertFileDoesNotExist($this->path);
    }
}
