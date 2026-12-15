<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Http;

use Closure;
use EnrolmentSync\Application\ApplyReviewedImport;
use EnrolmentSync\Application\Dto\ImportResult;
use EnrolmentSync\Application\Port\ImportRunStore;
use EnrolmentSync\Application\Port\UploadStore;
use EnrolmentSync\Application\ReviewImport;
use EnrolmentSync\Domain\Classification\Action;
use EnrolmentSync\Domain\Classification\ReasonCode;
use EnrolmentSync\Domain\Classification\Removal;
use EnrolmentSync\Infrastructure\Report\RejectsCsvWriter;
use EnrolmentSync\Infrastructure\Report\SummaryOnlySink;

/**
 * HTTP adapter for the import use cases. It validates input and maps results to JSON.
 * No business rules here.
 */
final readonly class ImportController
{
    private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';
    private const ALLOWED_TYPES = ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel', 'application/octet-stream', ''];

    /** @param Closure(string): \EnrolmentSync\Application\Port\RowSource $rowSource */
    public function __construct(
        private ReviewImport $review,
        private ApplyReviewedImport $apply,
        private ImportRunStore $runs,
        private UploadStore $uploads,
        private Closure $rowSource,
        private int $maxUploadBytes,
    ) {
    }

    /** POST /api/imports (multipart, field "file") */
    public function upload(Request $request): Response
    {
        if ($request->contentLength > $this->maxUploadBytes) {
            throw new HttpError(413, 'file_too_large', sprintf('The file is larger than %d MB.', intdiv($this->maxUploadBytes, 1048576)));
        }
        $file = $request->files['file'] ?? null;
        if ($file === null || $file['error'] === UPLOAD_ERR_NO_FILE) {
            throw new HttpError(400, 'file_missing', 'Send the CSV file in the form field "file".');
        }
        if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || $file['size'] > $this->maxUploadBytes) {
            throw new HttpError(413, 'file_too_large', sprintf('The file is larger than %d MB.', intdiv($this->maxUploadBytes, 1048576)));
        }
        if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
            throw new HttpError(400, 'upload_failed', 'The upload did not complete.');
        }
        // The client name is used only to check the extension. It never becomes part of a path.
        if (strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)) !== 'csv') {
            throw new HttpError(415, 'not_csv', 'Only .csv files are accepted.');
        }
        $type = strtolower(trim(explode(';', (string) mime_content_type($file['tmp_name']))[0]));
        if (!in_array($type, self::ALLOWED_TYPES, true) && !str_starts_with($type, 'text/')) {
            throw new HttpError(415, 'not_csv', 'The file content is not text.');
        }

        $runId = self::uuid();
        $path = $this->uploads->keep($runId, $file['tmp_name']);
        $sha = (string) hash_file('sha256', $path);
        $result = $this->review->execute($runId, ($this->rowSource)($path), $sha, new SummaryOnlySink());

        return Response::json(201, ['id' => $runId, 'status' => 'previewed', 'token' => $result->token] + self::result($result));
    }

    /** GET /api/imports/{id} */
    public function show(string $id): Response
    {
        $run = $this->runs->find(self::id($id)) ?? throw new HttpError(404, 'not_found', 'The import run does not exist or has expired.');

        return Response::json(200, ['id' => $run->id, 'status' => $run->status, 'created_at' => $run->createdAt, 'summary' => $run->summary]);
    }

    /** GET /api/imports/{id}/rows?action=&reason=&page=&per_page= */
    public function rows(string $id, Request $request): Response
    {
        $id = self::id($id);
        $action = self::enumParam($request, 'action', Action::tryFrom(...));
        $reason = self::enumParam($request, 'reason', ReasonCode::tryFrom(...));
        $page = self::intParam($request, 'page', 1, 1, 100_000);
        $perPage = self::intParam($request, 'per_page', 50, 1, 500);
        if ($this->runs->find($id) === null) {
            throw new HttpError(404, 'not_found', 'The import run does not exist or has expired.');
        }
        $result = $this->runs->rows($id, $action, $reason, $page, $perPage);

        return Response::json(200, [
            'rows' => $result->rows, 'total' => $result->total, 'page' => $result->page, 'per_page' => $result->perPage,
        ]);
    }

    /** POST /api/imports/{id}/apply  body: {"token": "..."} */
    public function apply(string $id, Request $request): Response
    {
        $id = self::id($id);
        $body = json_decode($request->body, true);
        $token = is_array($body) && is_string($body['token'] ?? null) ? $body['token'] : '';
        if ($token === '') {
            throw new HttpError(400, 'token_missing', 'Send {"token": "..."} from the preview.');
        }
        $path = $this->uploads->pathFor($id) ?? throw new HttpError(404, 'not_found', 'The uploaded file does not exist or has expired.');
        $sha = (string) hash_file('sha256', $path);
        $result = $this->apply->execute($id, $token, ($this->rowSource)($path), $sha, new SummaryOnlySink());

        return Response::json(200, ['id' => $id, 'status' => 'applied'] + self::result($result));
    }

    /** GET /api/imports/{id}/rejects.csv */
    public function rejects(string $id): Response
    {
        $id = self::id($id);
        if ($this->runs->find($id) === null) {
            throw new HttpError(404, 'not_found', 'The import run does not exist or has expired.');
        }
        $rows = $this->runs->rejects($id);

        return new Response(200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="rejects.csv"',
        ], stream: static function ($output) use ($rows): void {
            (new RejectsCsvWriter())->write($output, $rows);
        });
    }

    /** @return array{summary: array<string, mixed>, removals: list<array{email: string, course_code: string, role: string}>} */
    private static function result(ImportResult $result): array
    {
        return [
            'summary' => $result->summary->toArray(),
            'removals' => array_map(
                static fn (Removal $r): array => ['email' => $r->email, 'course_code' => $r->courseCode, 'role' => $r->role],
                $result->removals,
            ),
        ];
    }

    private static function id(string $id): string
    {
        if (preg_match(self::UUID, $id) !== 1) {
            throw new HttpError(404, 'not_found', 'The import run does not exist.');
        }

        return $id;
    }

    /**
     * @template T
     *
     * @param callable(string): (T|null) $from
     *
     * @return T|null
     */
    private static function enumParam(Request $request, string $name, callable $from): mixed
    {
        $value = $request->query[$name] ?? '';
        if ($value === '') {
            return null;
        }

        return $from($value) ?? throw new HttpError(400, 'bad_parameter', sprintf('Unknown %s "%s".', $name, mb_substr($value, 0, 30)));
    }

    private static function intParam(Request $request, string $name, int $default, int $min, int $max): int
    {
        $value = $request->query[$name] ?? '';
        if ($value === '') {
            return $default;
        }
        if (!ctype_digit($value) || (int) $value < $min || (int) $value > $max) {
            throw new HttpError(400, 'bad_parameter', sprintf('%s must be a whole number from %d to %d.', $name, $min, $max));
        }

        return (int) $value;
    }

    private static function uuid(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
