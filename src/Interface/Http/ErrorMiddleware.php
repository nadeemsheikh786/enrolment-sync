<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Http;

use EnrolmentSync\Application\ApplyRefused;
use EnrolmentSync\Application\InvalidImportFile;
use EnrolmentSync\Application\Port\DatabaseUnavailable;
use EnrolmentSync\Application\Port\ImportBusy;
use EnrolmentSync\Application\Port\ImportLog;
use Throwable;

/**
 * Turns every exception into a JSON error with a safe code and message.
 * No stack trace, SQL or file path ever goes to the client; full detail goes to the log with an error id.
 */
final readonly class ErrorMiddleware implements Middleware
{
    public function __construct(private ImportLog $log)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        try {
            return $next($request);
        } catch (HttpError $e) {
            return Response::error($e->status, $e->errorCode, $e->getMessage());
        } catch (InvalidImportFile $e) {
            return Response::error(422, 'invalid_file', $e->getMessage());
        } catch (ApplyRefused $e) {
            return Response::error($e->errorCode === 'already_applied' ? 409 : 403, $e->errorCode, $e->getMessage());
        } catch (ImportBusy $e) {
            return Response::error(409, 'import_busy', $e->getMessage());
        } catch (DatabaseUnavailable $e) {
            return Response::error(503, 'database_error', $e->getMessage());
        } catch (Throwable $e) {
            $errorId = bin2hex(random_bytes(6));
            $this->log->error('http.unexpected', [
                'error_id' => $errorId, 'type' => $e::class, 'message' => $e->getMessage(),
                'where' => basename($e->getFile()) . ':' . $e->getLine(), 'path' => $request->path,
            ]);

            return Response::error(500, 'internal_error', 'Unexpected error. Reference: ' . $errorId);
        }
    }
}
