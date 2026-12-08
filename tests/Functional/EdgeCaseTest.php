<?php

declare(strict_types=1);

namespace App\Tests\Functional;

/**
 * Cas limites et gestion d'erreurs de l'API.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class EdgeCaseTest extends ApiTestCase
{
    public function testUnauthenticatedAccessToProtectedEndpoint(): void
    {
        $this->client->request('GET', '/api/me/permissions', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(401, $this->status());
    }

    public function testInvalidJsonPayloadOnLogin(): void
    {
        $this->client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: 'invalid json {');

        self::assertSame(400, $this->status());
    }

    public function testMissingRequiredFields(): void
    {
        $this->request('POST', '/api/users/create', ['phone' => '1234567890']);

        $this->assertStatus(400, 'POST /api/users/create sans champs requis');
        $body = $this->json();
        self::assertArrayHasKey('violations', $body);
        self::assertNotEmpty($body['violations']);
    }

    public function testNonexistentResource(): void
    {
        $this->request('GET', '/api/users/00000000-0000-4000-8000-000000000000');

        self::assertSame(404, $this->status());
    }

    public function testInvalidUuidFormat(): void
    {
        $this->request('GET', '/api/users/invalid-uuid-format');

        self::assertContains($this->status(), [400, 404]);
    }

    public function testMethodNotAllowed(): void
    {
        $this->client->request('DELETE', '/api/login', server: ['HTTP_ACCEPT' => 'application/json']);

        self::assertSame(405, $this->status());
    }
}
