<?php

declare(strict_types=1);

use EnrolmentSync\Config\Services;
use EnrolmentSync\Infrastructure\System\EnvConfig;
use EnrolmentSync\Interface\Http\ApiTokenMiddleware;
use EnrolmentSync\Interface\Http\ErrorMiddleware;
use EnrolmentSync\Interface\Http\HttpKernel;
use EnrolmentSync\Interface\Http\ImportController;
use EnrolmentSync\Interface\Http\Request;
use EnrolmentSync\Interface\Http\Response;
use EnrolmentSync\Interface\Http\SecurityHeadersMiddleware;

// In Docker the autoloader lives outside the bind-mounted code (COMPOSER_VENDOR_DIR), so the container never writes to your folder.
require (getenv('COMPOSER_VENDOR_DIR') ?: dirname(__DIR__) . '/vendor') . '/autoload.php';

// Composition root for the HTTP API. Configuration errors stop the request with a generic message.
try {
    $services = new Services(EnvConfig::fromEnvironment());
    $config = $services->config();
    $config->previewTokenSecret(); // refuse to serve without a strong secret
    $kernel = new HttpKernel(
        new ImportController(
            $services->reviewImport(),
            $services->applyReviewedImport(),
            $services->runs(),
            $services->uploads(),
            $services->rowSource(...),
            $config->maxUploadBytes(),
        ),
        [
            new SecurityHeadersMiddleware($config->corsOrigin()),
            new ErrorMiddleware($services->log()),
            new ApiTokenMiddleware($config->apiToken()),
        ],
        static fn (): bool => $services->databaseIsUp(),
    );
} catch (Throwable $e) {
    error_log('enrolment-sync: configuration error: ' . $e->getMessage());
    Response::error(500, 'configuration_error', 'The server is not configured. See the server log.')->send();

    return;
}

$kernel->handle(Request::fromGlobals())->send();
