<?php

declare(strict_types=1);

namespace App\Tests\Functional;

/**
 * /api/health répond sans jeton : c'est une sonde pour du monitoring externe,
 * pas un endpoint métier. Le test appelle donc le client directement plutôt
 * que via ApiTestCase::request(), qui pose toujours un Bearer.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class HealthCheckTest extends ApiTestCase
{
    public function testHealthCheckIsPubliclyReachable(): void
    {
        $this->client->request('GET', '/api/health', server: ['HTTP_ACCEPT' => 'application/json']);

        $this->assertStatus(200, 'GET /api/health sans jeton');
        self::assertSame(['status' => 'ok'], $this->json());
    }
}
