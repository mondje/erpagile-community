<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Tests\Functional\ApiTestCase;

/**
 * Installation initiale : un seul administrateur peut être créé par ce point d'entrée public.
 *
 * Le cas « base vide → 201 » est couvert par le parcours d'installation de bout en bout ;
 * ici la base contient déjà l'administrateur des tests.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class UserControllerTest extends ApiTestCase
{
    public function testHasInitialUserIsPublic(): void
    {
        $this->client->request('GET', '/system/users/has-initial-user');

        self::assertSame(200, $this->status());
        self::assertTrue($this->json()['hasUser']);
    }

    public function testCreateInitialIsRefusedOnceAUserExists(): void
    {
        $this->client->request(
            'POST',
            '/system/users/create-initial',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['email' => 'second@erp.test', 'password' => 'InitPass123!'])
        );

        self::assertSame(403, $this->status());
    }
}
