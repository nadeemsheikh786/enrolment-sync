<?php

declare(strict_types=1);

namespace EnrolmentSync\Tests\Security;

use EnrolmentSync\Tests\Support\HttpServer;
use EnrolmentSync\Tests\Support\TestDatabase;
use PHPUnit\Framework\TestCase;

final class ApiTokenTest extends TestCase
{
    public function testApiTokenIsRequiredWhenSet(): void
    {
        TestDatabase::migrator($this);
        $server = new HttpServer(18_083, ['API_TOKEN' => 'a-long-enough-api-token']);
        try {
            $missing = $server->request('GET', '/api/imports/00000000-0000-4000-8000-000000000000');
            $wrong = $server->request('GET', '/api/imports/00000000-0000-4000-8000-000000000000', '', ['Authorization' => 'Bearer nope']);
            $right = $server->request('GET', '/api/imports/00000000-0000-4000-8000-000000000000', '', ['Authorization' => 'Bearer a-long-enough-api-token']);
            $health = $server->request('GET', '/api/health');
        } finally {
            $server->stop();
        }

        self::assertSame(401, $missing['status']);
        self::assertSame(401, $wrong['status']);
        self::assertSame(404, $right['status'], 'authorised: reaches the controller');
        self::assertNotSame(401, $health['status'], 'health stays open for container checks');
    }

    public function testServerRefusesAWeakPreviewSecret(): void
    {
        $server = new HttpServer(18_084, ['PREVIEW_TOKEN_SECRET' => 'short']);
        try {
            $response = $server->request('GET', '/api/health');
        } finally {
            $server->stop();
        }

        self::assertSame(500, $response['status']);
        self::assertSame('configuration_error', HttpServer::text($response, 'error.code'));
        self::assertStringNotContainsString('PREVIEW_TOKEN_SECRET', $response['body'], 'detail goes to the log only');
    }
}
