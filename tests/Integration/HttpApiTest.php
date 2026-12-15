<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Tests\Support\HttpServer;
use EnrolmentSync\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class HttpApiTest extends TestCase
{
    private static ?HttpServer $server = null;

    protected function setUp(): void
    {
        TestDatabase::resetSchema($this);
        self::$server ??= new HttpServer(18_081);
    }

    public static function tearDownAfterClass(): void
    {
        self::$server?->stop();
        self::$server = null;
    }

    private function server(): HttpServer
    {
        return self::$server ?? throw new \LogicException('No server.');
    }

    private static function sample(): string
    {
        return (string) file_get_contents(dirname(__DIR__, 2) . '/sample/enrolments_sample.csv');
    }

    public function testHealth(): void
    {
        $response = $this->server()->request('GET', '/api/health');

        self::assertSame(200, $response['status']);
        self::assertSame(['status' => 'ok', 'database' => 'ok'], $response['json']);
        self::assertSame('nosniff', $response['headers']['x-content-type-options']);
        self::assertSame('DENY', $response['headers']['x-frame-options']);
        self::assertSame('no-referrer', $response['headers']['referrer-policy']);
        self::assertStringContainsString("default-src 'none'", $response['headers']['content-security-policy']);
    }

    public function testUploadPreviewFilterRejectsAndApply(): void
    {
        $preview = $this->server()->upload(self::sample());
        self::assertSame(201, $preview['status'], $preview['body']);
        self::assertSame('previewed', $preview['json']['status']);
        self::assertIsArray($preview['json']['summary']);
        self::assertSame(['create' => 32, 'update' => 0, 'unchanged' => 0, 'skip' => 2, 'conflict' => 2], $preview['json']['summary']['actions']);
        $id = HttpServer::text($preview, 'id');
        $token = HttpServer::text($preview, 'token');

        $conflicts = $this->server()->request('GET', "/api/imports/$id/rows?action=conflict");
        self::assertSame(2, $conflicts['json']['total']);
        $page = $this->server()->request('GET', "/api/imports/$id/rows?page=2&per_page=10");
        self::assertIsArray($page['json']['rows']);
        self::assertCount(10, $page['json']['rows']);

        $rejects = $this->server()->request('GET', "/api/imports/$id/rejects.csv");
        self::assertSame('attachment; filename="rejects.csv"', $rejects['headers']['content-disposition']);
        self::assertStringStartsWith('text/csv', $rejects['headers']['content-type']);
        self::assertCount(5, array_filter(explode("\n", $rejects['body'])), 'header + 4 rejected rows');

        $applied = $this->server()->request('POST', "/api/imports/$id/apply", json_encode(['token' => $token], JSON_THROW_ON_ERROR), ['Content-Type' => 'application/json']);
        self::assertSame(200, $applied['status'], $applied['body']);
        self::assertSame('applied', $applied['json']['status']);

        $again = $this->server()->upload(self::sample());
        self::assertSame(32, HttpServer::field($again, 'summary.actions.unchanged'));
    }

    public function testCorsAllowsOnlyTheConfiguredOrigin(): void
    {
        $allowed = $this->server()->request('OPTIONS', '/api/imports', '', ['Origin' => 'http://localhost:5173']);
        $other = $this->server()->request('OPTIONS', '/api/imports', '', ['Origin' => 'https://evil.example']);

        self::assertSame(204, $allowed['status']);
        self::assertSame('http://localhost:5173', $allowed['headers']['access-control-allow-origin']);
        self::assertArrayNotHasKey('access-control-allow-origin', $other['headers']);
    }

    public function testParametersAreValidated(): void
    {
        $id = HttpServer::text($this->server()->upload(self::sample()), 'id');

        self::assertSame(400, $this->server()->request('GET', "/api/imports/$id/rows?reason=nope")['status']);
        self::assertSame(400, $this->server()->request('GET', "/api/imports/$id/rows?per_page=100000")['status']);
        self::assertSame(400, $this->server()->request('GET', "/api/imports/$id/rows?page=-1")['status']);
        self::assertSame(404, $this->server()->request('GET', '/api/imports/not-a-uuid/rows')['status']);
        self::assertSame(404, $this->server()->request('GET', '/api/imports/00000000-0000-4000-8000-000000000000')['status']);
        self::assertSame(405, $this->server()->request('DELETE', "/api/imports/$id")['status']);
        self::assertSame(404, $this->server()->request('GET', '/api/nothing')['status']);
    }

    public function testFileLevelErrorsAreClear(): void
    {
        $response = $this->server()->upload("email,first_name\na@x.com,Ann\n");

        self::assertSame(422, $response['status']);
        self::assertSame('invalid_file', HttpServer::text($response, 'error.code'));
        self::assertStringContainsString('missing required columns', HttpServer::text($response, 'error.message'));
    }
}
