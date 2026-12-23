<?php

namespace Logtakes\Php\Tests;

use Logtakes\Php\Reporter;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ReporterTest extends TestCase
{
    private const HOST = '127.0.0.1:8971';
    private static $server;
    private static string $payloadFile;

    public static function setUpBeforeClass(): void
    {
        self::$payloadFile = sys_get_temp_dir().DIRECTORY_SEPARATOR.'logtakes-php-test-payload.json';
        putenv('LOGTAKES_TEST_PAYLOAD='.self::$payloadFile);
        self::$server = proc_open([PHP_BINARY, '-S', self::HOST, __DIR__.'/ingest.php'], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes);
        for ($i = 0; $i < 50; $i++) {
            if ($socket = @fsockopen('127.0.0.1', 8971)) {
                fclose($socket);
                return;
            }
            usleep(100000);
        }
        self::fail('Test ingest server did not start.');
    }

    public static function tearDownAfterClass(): void
    {
        proc_terminate(self::$server);
        @unlink(self::$payloadFile);
    }

    private function dsn(string $path = '/api/v1/php/7/events', string $token = 'token123'): string
    {
        return 'http://'.$token.'@'.self::HOST.$path;
    }

    private function payload(): array
    {
        return json_decode(file_get_contents(self::$payloadFile), true);
    }

    public function test_delivery_returns_the_issue_url(): void
    {
        $reporter = new Reporter($this->dsn(), __DIR__, ['Inventory unavailable']);

        $this->assertSame('http://app.example.test/i/1', $reporter->capture(new RuntimeException('Inventory unavailable')));
        $this->assertNull($reporter->failure);
        $this->assertSame('Inventory unavailable', $this->payload()['message']);
        $this->assertSame('ReporterTest.php', $this->payload()['file']);
    }

    public function test_other_messages_are_masked(): void
    {
        (new Reporter($this->dsn(), __DIR__))->capture(new RuntimeException('customer 017 secret'));

        $this->assertSame('[masked]', $this->payload()['message']);
    }

    public function test_token_may_contain_dash_and_underscore(): void
    {
        $this->assertNotNull((new Reporter($this->dsn(token: 'tok-1_a'), __DIR__))->capture(new RuntimeException('x')));
    }

    public function test_invalid_dsn_explains_the_failure(): void
    {
        $reporter = new Reporter($this->dsn('/api/v1/laravel/7/events'), __DIR__);

        $this->assertNull($reporter->capture(new RuntimeException('x')));
        $this->assertStringContainsString('DSN is invalid', $reporter->failure);
    }

    public function test_timeout_explains_the_failure(): void
    {
        $reporter = new Reporter($this->dsn(token: 'slow'), __DIR__, timeoutMs: 200);

        $this->assertNull($reporter->capture(new RuntimeException('x')));
        $this->assertStringContainsString('timed out', $reporter->failure);
    }

    public function test_default_timeout_waits_for_a_700_ms_response(): void
    {
        $this->assertNotNull((new Reporter($this->dsn(token: 'slow'), __DIR__))->capture(new RuntimeException('x')));
    }

    public function test_frames_have_class_names_and_no_source_path(): void
    {
        try {
            (function () { throw new RuntimeException('x'); })();
        } catch (RuntimeException $error) {
            (new Reporter($this->dsn(), __DIR__))->capture($error);
        }

        $frames = $this->payload()['frames'];
        $this->assertSame(self::class.'->{closure}', $frames[0][0]);
        $this->assertStringNotContainsString(__DIR__, json_encode($frames));
    }
}
