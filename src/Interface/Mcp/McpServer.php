<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Mcp;

use Closure;
use EnrolmentSync\Application\ApplyRefused;
use EnrolmentSync\Application\ApplyReviewedImport;
use EnrolmentSync\Application\Dto\ImportResult;
use EnrolmentSync\Application\InvalidImportFile;
use EnrolmentSync\Application\Port\DatabaseUnavailable;
use EnrolmentSync\Application\Port\ImportBusy;
use EnrolmentSync\Application\Port\ImportLog;
use EnrolmentSync\Application\Port\RowSource;
use EnrolmentSync\Application\ReviewImport;
use EnrolmentSync\Domain\Classification\Removal;
use EnrolmentSync\Infrastructure\Report\SummaryOnlySink;
use EnrolmentSync\Infrastructure\Security\PathGuard;
use JsonException;
use Throwable;

/**
 * MCP server over stdio (JSON-RPC 2.0, 1 message per line). 2 tools on the shared import core:
 * - preview_import(file_path): classifies the file, saves the plan, returns the summary and a token.
 * - apply_import(file_path, token): refuses without a token that preview_import issued for the same file.
 * stdout carries only protocol messages; logs go to stderr.
 */
final readonly class McpServer
{
    /** Protocol versions this server implements, newest first. */
    private const PROTOCOLS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    /** @param Closure(string): RowSource $rowSource */
    public function __construct(
        private ReviewImport $review,
        private ApplyReviewedImport $apply,
        private PathGuard $paths,
        private Closure $rowSource,
        private ImportLog $log,
    ) {
    }

    /**
     * @param resource $input
     * @param resource $output
     */
    public function serve($input, $output): void
    {
        while (($line = fgets($input)) !== false) {
            if (trim($line) === '') {
                continue;
            }
            $response = $this->handle($line);
            if ($response !== null) {
                fwrite($output, json_encode($response, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
                fflush($output);
            }
        }
    }

    /** @return array<string, mixed>|null null for a notification (no id) */
    public function handle(string $line): ?array
    {
        try {
            $message = json_decode($line, true, 64, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return self::error(null, -32700, 'Parse error.');
        }
        if (!is_array($message) || ($message['jsonrpc'] ?? null) !== '2.0' || !is_string($message['method'] ?? null)) {
            return self::error(null, -32600, 'Invalid request.');
        }
        $id = $message['id'] ?? null;
        if (!is_int($id) && !is_string($id)) {
            return null; // A notification, for example notifications/initialized.
        }
        $params = is_array($message['params'] ?? null) ? $message['params'] : [];

        return match ($message['method']) {
            'initialize' => self::result($id, [
                // Answer with the client's version if we support it, otherwise with our newest (MCP version negotiation).
                'protocolVersion' => in_array($params['protocolVersion'] ?? null, self::PROTOCOLS, true) ? $params['protocolVersion'] : self::PROTOCOLS[0],
                'capabilities' => ['tools' => ['listChanged' => false]],
                'serverInfo' => ['name' => 'enrolment-sync', 'version' => '1.0.0'],
            ]),
            'ping' => self::result($id, []),
            'tools/list' => self::result($id, ['tools' => self::tools()]),
            'tools/call' => self::result($id, $this->call($params)),
            default => self::error($id, -32601, 'Method not found.'),
        };
    }

    /**
     * @param array<mixed> $params
     *
     * @return array{content: list<array{type: string, text: string}>, isError: bool}
     */
    private function call(array $params): array
    {
        $arguments = is_array($params['arguments'] ?? null) ? $params['arguments'] : [];
        $filePath = is_string($arguments['file_path'] ?? null) ? $arguments['file_path'] : '';
        try {
            return match ($params['name'] ?? null) {
                'preview_import' => $this->preview($filePath),
                'apply_import' => $this->applyImport($filePath, is_string($arguments['token'] ?? null) ? $arguments['token'] : ''),
                default => self::toolError('unknown_tool', 'Unknown tool.'),
            };
        } catch (InvalidImportFile $e) {
            return self::toolError('invalid_file', $e->getMessage());
        } catch (ApplyRefused $e) {
            return self::toolError($e->errorCode, $e->getMessage());
        } catch (ImportBusy | DatabaseUnavailable $e) {
            return self::toolError('database_error', $e->getMessage());
        } catch (Throwable $e) {
            $this->log->error('mcp.unexpected', ['type' => $e::class, 'message' => $e->getMessage()]);

            return self::toolError('internal_error', 'Unexpected error. Nothing was changed.');
        }
    }

    /** @return array{content: list<array{type: string, text: string}>, isError: bool} */
    private function preview(string $filePath): array
    {
        $path = $this->paths->resolve($filePath);
        $runId = self::uuid();
        $result = $this->review->execute($runId, ($this->rowSource)($path), (string) hash_file('sha256', $path), new SummaryOnlySink());

        // The MCP token carries the run id, so apply_import needs only the file and the token.
        return self::toolResult(['token' => $runId . ':' . $result->token, 'next_step' => 'Review the summary and removals. To write, call apply_import with the same file_path and this token.'] + self::describe($result));
    }

    /** @return array{content: list<array{type: string, text: string}>, isError: bool} */
    private function applyImport(string $filePath, string $token): array
    {
        if (preg_match('/^([0-9a-f-]{36}):(.+)$/', $token, $m) !== 1) {
            return self::toolError('token_missing', 'apply_import needs the token from preview_import for the same file. Call preview_import first.');
        }
        $path = $this->paths->resolve($filePath);
        $result = $this->apply->execute($m[1], $m[2], ($this->rowSource)($path), (string) hash_file('sha256', $path), new SummaryOnlySink());

        return self::toolResult(['status' => 'applied'] + self::describe($result));
    }

    /** @return array<string, mixed> */
    private static function describe(ImportResult $result): array
    {
        return [
            'summary' => $result->summary->toArray(),
            'removals_sample' => array_map(
                static fn (Removal $r): array => ['email' => $r->email, 'course_code' => $r->courseCode, 'role' => $r->role],
                array_slice($result->removals, 0, 50),
            ),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function tools(): array
    {
        $file = ['type' => 'string', 'description' => 'Path of the CSV file, relative to the allowed folder (MCP_ALLOWED_DIR).'];

        return [
            [
                'name' => 'preview_import',
                'description' => 'Classify every row of an enrolment CSV file (create, update, unchanged, skip, conflict) without writing enrolment data. Returns counts, removals and a single-use token for apply_import.',
                'inputSchema' => ['type' => 'object', 'properties' => ['file_path' => $file], 'required' => ['file_path'], 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true],
            ],
            [
                'name' => 'apply_import',
                'description' => 'Write the import to the database. Refuses to run without the token that preview_import returned for the same, unchanged file. A token works only once.',
                'inputSchema' => [
                    'type' => 'object',
                    'properties' => ['file_path' => $file, 'token' => ['type' => 'string', 'description' => 'The token from preview_import.']],
                    'required' => ['file_path', 'token'],
                    'additionalProperties' => false,
                ],
                'annotations' => ['destructiveHint' => true, 'idempotentHint' => false],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return array{content: list<array{type: string, text: string}>, isError: bool}
     */
    private static function toolResult(array $data): array
    {
        return ['content' => [['type' => 'text', 'text' => json_encode($data, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]], 'isError' => false];
    }

    /** @return array{content: list<array{type: string, text: string}>, isError: bool} */
    private static function toolError(string $code, string $message): array
    {
        return ['content' => [['type' => 'text', 'text' => json_encode(['error' => $code, 'message' => $message], JSON_THROW_ON_ERROR)]], 'isError' => true];
    }

    /**
     * @param array<string, mixed> $result
     *
     * @return array<string, mixed>
     */
    private static function result(int|string $id, array $result): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result === [] ? new \stdClass() : $result];
    }

    /** @return array<string, mixed> */
    private static function error(int|string|null $id, int $code, string $message): array
    {
        return ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $code, 'message' => $message]];
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
