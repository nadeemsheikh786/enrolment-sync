<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Security;

use EnrolmentSync\Tests\Support\HttpServer;
use EnrolmentSync\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/** Plan section 5.9: upload limits, apply token rules, safe errors, API token, private logs. */
final class HttpSecurityTest extends TestCase
{
    private static ?HttpServer $server = null;
    private const HEADER = "email,first_name,last_name,course_code,role,starts_at,ends_at,status,source_updated_at\n";

    protected function setUp(): void
    {
        TestDatabase::resetSchema($this);
        self::$server ??= new HttpServer(18_082, ['MAX_UPLOAD_MB' => '1', 'PREVIEW_TOKEN_TTL_MIN' => '1']);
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

    /** @return array{id: string, token: string} */
    private function preview(string $csv): array
    {
        $response = $this->server()->upload($csv);
        self::assertSame(201, $response['status'], $response['body']);

        return ['id' => HttpServer::text($response, 'id'), 'token' => HttpServer::text($response, 'token')];
    }

    /** @return array{status: int, headers: array<string, string>, body: string, json: array<mixed>} */
    private function apply(string $id, ?string $token): array
    {
        $body = $token === null ? '{}' : json_encode(['token' => $token], JSON_THROW_ON_ERROR);

        return $this->server()->request('POST', "/api/imports/$id/apply", $body, ['Content-Type' => 'application/json']);
    }

    /** @param array{json: array<mixed>} $response */
    private static function errorCode(array $response): string
    {
        return HttpServer::text($response, 'error.code');
    }

    public function testOversizedFileIsRefused(): void
    {
        $response = $this->server()->upload(self::HEADER . str_repeat("a@x.com,Ann,Lee,CS101,student,2026-03-01,,active,2026-02-01\n", 20_000));

        self::assertSame(413, $response['status']);
    }

    public function testNonCsvExtensionIsRefused(): void
    {
        self::assertSame(415, $this->server()->upload(self::HEADER, 'evil.php')['status']);
    }

    public function testBinaryFileIsRefused(): void
    {
        $response = $this->server()->upload("\x89PNG\r\n\x1A\n\0\0\0\rIHDR\0\0\0\0", 'image.csv');

        self::assertContains($response['status'], [415, 422]);
    }

    public function testApplyWithoutTokenIsRefused(): void
    {
        $run = $this->preview(self::HEADER . "a@x.com,Ann,Lee,CS101,student,2026-03-01,,active,2026-02-01\n");

        $response = $this->apply($run['id'], null);

        self::assertSame(400, $response['status']);
        self::assertSame('token_missing', self::errorCode($response));
    }

    public function testApplyWithWrongTokenIsRefused(): void
    {
        $run = $this->preview(self::HEADER . "a@x.com,Ann,Lee,CS101,student,2026-03-01,,active,2026-02-01\n");

        $forged = $this->apply($run['id'], substr($run['token'], 0, -1) . (str_ends_with($run['token'], 'a') ? 'b' : 'a'));
        $later = $this->apply($run['id'], (string) (time() + 99_999) . '.' . explode('.', $run['token'])[1]);

        self::assertSame('token_invalid', self::errorCode($forged));
        self::assertSame('token_invalid', self::errorCode($later), 'changing the expiry breaks the signature');
        self::assertSame(0, (int) TestDatabase::scalar(TestDatabase::migrator($this), 'SELECT count(*) FROM enrolments'));
    }

    public function testTokenOfAnotherRunIsRefused(): void
    {
        $first = $this->preview(self::HEADER . "a@x.com,Ann,Lee,CS101,student,2026-03-01,,active,2026-02-01\n");
        $second = $this->preview(self::HEADER . "b@x.com,Bob,Lee,CS101,student,2026-03-01,,active,2026-02-01\n");

        self::assertSame('token_invalid', self::errorCode($this->apply($second['id'], $first['token'])));
    }

    public function testReusedTokenIsRefused(): void
    {
        $run = $this->preview(self::HEADER . "a@x.com,Ann,Lee,CS101,student,2026-03-01,,active,2026-02-01\n");

        self::assertSame(200, $this->apply($run['id'], $run['token'])['status']);
        $reused = $this->apply($run['id'], $run['token']);

        self::assertSame(409, $reused['status']);
        self::assertSame('already_applied', self::errorCode($reused));
    }

    public function testChangedFileIsRefused(): void
    {
        $run = $this->preview(self::HEADER . "a@x.com,Ann,Lee,CS101,student,2026-03-01,,active,2026-02-01\n");
        file_put_contents(sys_get_temp_dir() . '/enrolment-sync-test-uploads/' . $run['id'] . '.csv', self::HEADER . "evil@x.com,E,V,CS101,teacher,2026-03-01,,active,2026-02-01\n");

        $response = $this->apply($run['id'], $run['token']);

        self::assertSame('file_changed', self::errorCode($response));
    }

    public function testErrorResponsesContainNoInternals(): void
    {
        $responses = [
            $this->server()->upload("\"unclosed\n"),
            $this->server()->request('GET', '/api/imports/00000000-0000-4000-8000-000000000000/rows'),
            $this->server()->request('POST', '/api/imports/x/apply', 'not json', ['Content-Type' => 'application/json']),
        ];
        TestDatabase::dropSchema(TestDatabase::migrator($this));
        $responses[] = $this->server()->upload(self::HEADER . "a@x.com,Ann,Lee,CS101,student,2026-03-01,,active,2026-02-01\n");

        foreach ($responses as $response) {
            self::assertArrayHasKey('error', $response['json'], $response['body']);
            foreach (['SELECT', 'SQLSTATE', '.php', '#0 ', 'Stack trace', '/home/', '/tmp/'] as $leak) {
                self::assertStringNotContainsString($leak, $response['body']);
            }
        }
        self::assertSame(503, $responses[3]['status']);
    }

    public function testLogsContainNoFullEmailAddress(): void
    {
        $this->preview(self::HEADER . "secret.person@example.com,Ann,Lee,CS101,student,2026-03-01,,active,2026-02-01\n\xE9\n");
        TestDatabase::migrator($this)->exec("ALTER TABLE people ADD CONSTRAINT test_block CHECK (email <> 'secret.person@example.com')");
        $run = $this->preview(self::HEADER . "secret.person@example.com,Ann,Lee,CS101,student,2026-03-01,,active,2026-02-01\n");
        $this->apply($run['id'], $run['token']);

        self::assertStringNotContainsString('secret.person@example.com', $this->server()->log());
    }
}
