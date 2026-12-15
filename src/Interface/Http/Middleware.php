<?php

declare(strict_types=1);

namespace EnrolmentSync\Interface\Http;

interface Middleware
{
    /** @param callable(Request): Response $next */
    public function process(Request $request, callable $next): Response;
}
