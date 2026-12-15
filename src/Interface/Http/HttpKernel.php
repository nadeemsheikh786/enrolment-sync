<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Http;

use Closure;

/** Routes a request through the middleware chain to 1 controller method. */
final readonly class HttpKernel
{
    /**
     * @param list<Middleware>        $middleware outermost first
     * @param Closure(): bool         $databaseUp
     */
    public function __construct(
        private ImportController $imports,
        private array $middleware,
        private Closure $databaseUp,
    ) {
    }

    public function handle(Request $request): Response
    {
        $handler = fn (Request $r): Response => $this->route($r);
        foreach (array_reverse($this->middleware) as $middleware) {
            $next = $handler;
            $handler = static fn (Request $r): Response => $middleware->process($r, $next);
        }

        return $handler($request);
    }

    private function route(Request $request): Response
    {
        $m = [];
        $route = match (true) {
            $request->path === '/api/health' => ['GET', fn (): Response => $this->health()],
            $request->path === '/api/imports' => ['POST', fn (): Response => $this->imports->upload($request)],
            preg_match('#^/api/imports/([^/]+)$#', $request->path, $m) === 1 => ['GET', fn (): Response => $this->imports->show($m[1])],
            preg_match('#^/api/imports/([^/]+)/rows$#', $request->path, $m) === 1 => ['GET', fn (): Response => $this->imports->rows($m[1], $request)],
            preg_match('#^/api/imports/([^/]+)/apply$#', $request->path, $m) === 1 => ['POST', fn (): Response => $this->imports->apply($m[1], $request)],
            preg_match('#^/api/imports/([^/]+)/rejects\.csv$#', $request->path, $m) === 1 => ['GET', fn (): Response => $this->imports->rejects($m[1])],
            default => throw new HttpError(404, 'not_found', 'No such endpoint.'),
        };
        if ($request->method !== $route[0]) {
            throw new HttpError(405, 'method_not_allowed', sprintf('Use %s for this endpoint.', $route[0]));
        }

        return ($route[1])();
    }

    private function health(): Response
    {
        $up = ($this->databaseUp)();

        return Response::json($up ? 200 : 503, ['status' => $up ? 'ok' : 'degraded', 'database' => $up ? 'ok' : 'unavailable']);
    }
}
