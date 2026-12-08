<?php

declare(strict_types=1);

namespace App\Tests\Functional;

/**
 * /api/me/permissions doit porter la société par défaut et les sociétés
 * autorisées de l'utilisateur : le sélecteur de société du frontend en dépend
 * entièrement, et un oubli de sérialisation silencieux ne casse aucun test qui
 * ne vérifie que le statut HTTP.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class UserMePermissionsTest extends ApiTestCase
{
    public function testPermissionsExposeDefaultAndAuthorizedCompanies(): void
    {
        $this->request('GET', '/api/me/permissions');
        $this->assertStatus(200, 'GET /api/me/permissions');

        $body = $this->json();
        self::assertIsArray($body);
        self::assertArrayHasKey('user', $body);

        $user = $body['user'];
        self::assertArrayHasKey('defaultCompany', $user);
        self::assertSame($this->company->getId(), $user['defaultCompany']['id'] ?? null);
        self::assertSame($this->company->getName(), $user['defaultCompany']['name'] ?? null);

        self::assertArrayHasKey('authorizedCompanies', $user);
        self::assertIsArray($user['authorizedCompanies']);
        $ids = array_column($user['authorizedCompanies'], 'id');
        self::assertContains($this->company->getId(), $ids);
    }
}
