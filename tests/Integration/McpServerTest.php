<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Integration;

use EnrolmentSync\Tests\Support\Json;
use EnrolmentSync\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

/** Runs the real bin/mcp-server and talks JSON-RPC over its stdin and stdout. */
final class McpServerTest extends TestCase
{
    private string $dir = '';
    /** @var resource */
    private $process;
    /** @var array<int, resource> */
    private array $pipes = [];
    private int $nextId = 1;

    protected function setUp(): void
    {
        TestDatabase::resetSchema($this);
        $this->dir = sys_get_temp_dir() . '/mcp-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        copy(dirname(__DIR__, 2) . '/sample/enrolments_sample.csv', $this->dir . '/sample.csv');
        file_put_contents(dirname($this->dir) . '/outside.csv', 'x');

        $db = TestDatabase::config();
        $migrator = TestDatabase::migratorConfig();
        $process = proc_open([PHP_BINARY, dirname(__DIR__, 2) . '/bin/mcp-server'], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $this->pipes, null, [
            'PATH' => (string) getenv('PATH'), 'SYNC_DOTENV' => '0',
            'DB_HOST' => $db->host, 'DB_PORT' => (string) $db->port, 'DB_NAME' => $db->database,
            'DB_APP_USER' => $db->user, 'DB_APP_PASSWORD' => $db->password,
            'DB_MIGRATOR_USER' => $migrator->user, 'DB_MIGRATOR_PASSWORD' => $migrator->password,
            'MCP_ALLOWED_DIR' => $this->dir, 'PREVIEW_TOKEN_SECRET' => str_repeat('m', 40),
        ]);
        self::assertIsResource($process);
        $this->process = $process;
    }

    protected function tearDown(): void
    {
        if ($this->pipes !== []) {
            fclose($this->pipes[0]);
            fclose($this->pipes[1]);
            proc_close($this->process);
        }
        if ($this->dir !== '') {
            exec('rm -rf ' . escapeshellarg($this->dir) . ' ' . escapeshellarg(dirname($this->dir) . '/outside.csv'));
        }
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return array<mixed>
     */
    private function rpc(string $method, array $params = []): array
    {
        $message = ['jsonrpc' => '2.0', 'id' => $this->nextId++, 'method' => $method, 'params' => $params];
        fwrite($this->pipes[0], json_encode($message, JSON_THROW_ON_ERROR) . "\n");
        $line = fgets($this->pipes[1]);
        self::assertIsString($line, 'the server answered');
        $decoded = json_decode($line, true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($decoded);

        return $decoded;
    }

    /**
     * @param array<string, string> $arguments
     *
     * @return array{error: bool, data: array<mixed>}
     */
    private function tool(string $name, array $arguments): array
    {
        $response = $this->rpc('tools/call', ['name' => $name, 'arguments' => $arguments]);
        $data = json_decode(Json::text($response, 'result.content.0.text'), true);

        return ['error' => Json::at($response, 'result.isError') === true, 'data' => is_array($data) ? $data : []];
    }

    public function testHandshakeAndToolList(): void
    {
        $init = $this->rpc('initialize', ['protocolVersion' => '2025-06-18', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']]);
        fwrite($this->pipes[0], json_encode(['jsonrpc' => '2.0', 'method' => 'notifications/initialized'], JSON_THROW_ON_ERROR) . "\n");
        $tools = $this->rpc('tools/list');

        self::assertSame('enrolment-sync', Json::text($init, 'result.serverInfo.name'));
        self::assertSame(['preview_import', 'apply_import'], [Json::text($tools, 'result.tools.0.name'), Json::text($tools, 'result.tools.1.name')]);
        self::assertSame(-32601, Json::at($this->rpc('nope'), 'error.code'));
        self::assertSame('2025-06-18', Json::text($init, 'result.protocolVersion'), 'a supported version is kept');
        $future = $this->rpc('initialize', ['protocolVersion' => '2099-01-01', 'capabilities' => [], 'clientInfo' => ['name' => 'test', 'version' => '1']]);
        self::assertSame('2025-11-25', Json::text($future, 'result.protocolVersion'), 'an unknown version gets our newest');
    }

    public function testApplyIsRefusedWithoutAPreviewToken(): void
    {
        $noToken = $this->tool('apply_import', ['file_path' => 'sample.csv', 'token' => '']);
        $fakeToken = $this->tool('apply_import', ['file_path' => 'sample.csv', 'token' => '00000000-0000-4000-8000-000000000000:1.abc']);

        self::assertTrue($noToken['error']);
        self::assertSame('token_missing', $noToken['data']['error'] ?? null);
        self::assertTrue($fakeToken['error']);
        self::assertSame(0, (int) TestDatabase::scalar(TestDatabase::migrator($this), 'SELECT count(*) FROM enrolments'));
    }

    public function testPreviewThenApplyOnceOnly(): void
    {
        $preview = $this->tool('preview_import', ['file_path' => 'sample.csv']);
        self::assertFalse($preview['error']);
        self::assertSame(32, Json::at($preview['data'], 'summary.actions.create'));
        $token = Json::text($preview['data'], 'token');

        $apply = $this->tool('apply_import', ['file_path' => 'sample.csv', 'token' => $token]);
        $again = $this->tool('apply_import', ['file_path' => 'sample.csv', 'token' => $token]);

        self::assertFalse($apply['error']);
        self::assertSame('applied', $apply['data']['status'] ?? null);
        self::assertSame('already_applied', $again['data']['error'] ?? null);
        self::assertSame(32, (int) TestDatabase::scalar(TestDatabase::migrator($this), 'SELECT count(*) FROM enrolments'));
    }

    public function testTokenIsBoundToTheFile(): void
    {
        $token = Json::text($this->tool('preview_import', ['file_path' => 'sample.csv'])['data'], 'token');
        file_put_contents($this->dir . '/sample.csv', "\nchanged", FILE_APPEND);

        self::assertSame('file_changed', $this->tool('apply_import', ['file_path' => 'sample.csv', 'token' => $token])['data']['error'] ?? null);
    }

    public function testPathsOutsideTheAllowedFolderAreRefused(): void
    {
        foreach (['../outside.csv', '/etc/passwd', 'sub/../../outside.csv'] as $path) {
            $result = $this->tool('preview_import', ['file_path' => $path]);
            self::assertTrue($result['error'], $path);
            self::assertSame('invalid_file', $result['data']['error'] ?? null, $path);
        }
    }
}
