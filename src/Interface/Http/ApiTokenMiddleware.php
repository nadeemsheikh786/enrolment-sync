<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Http;

/** Decision D17: when API_TOKEN is set, every /api/* call except health needs "Authorization: Bearer <token>". */
final readonly class ApiTokenMiddleware implements Middleware
{
    public function __construct(private ?string $token)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        if ($this->token === null || $request->method === 'OPTIONS' || $request->path === '/api/health') {
            return $next($request);
        }
        $given = $request->header('Authorization');
        if (!str_starts_with($given, 'Bearer ') || !hash_equals($this->token, substr($given, 7))) {
            return Response::error(401, 'unauthorized', 'A valid API token is required.');
        }

        return $next($request);
    }
}
