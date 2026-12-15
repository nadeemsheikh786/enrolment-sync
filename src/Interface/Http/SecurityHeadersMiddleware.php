<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Http;

/** Security headers on every response, and CORS for the 1 allowed UI origin. */
final readonly class SecurityHeadersMiddleware implements Middleware
{
    public function __construct(private string $allowedOrigin)
    {
    }

    public function process(Request $request, callable $next): Response
    {
        $response = $request->method === 'OPTIONS' ? new Response(204) : $next($request);

        $headers = [
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
            'X-Frame-Options' => 'DENY',
            'Cache-Control' => 'no-store',
            'Vary' => 'Origin',
        ];
        if ($request->header('Origin') === $this->allowedOrigin) {
            $headers += [
                'Access-Control-Allow-Origin' => $this->allowedOrigin,
                'Access-Control-Allow-Methods' => 'GET, POST, OPTIONS',
                'Access-Control-Allow-Headers' => 'Content-Type, Authorization',
                'Access-Control-Expose-Headers' => 'Content-Disposition',
                'Access-Control-Max-Age' => '600',
            ];
        }

        return $response->withHeaders($headers);
    }
}
