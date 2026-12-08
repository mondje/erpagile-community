<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Shared\Enum\UserType;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Parcours réel du frontend : connexion par /api/login (vrai mot de passe haché),
 * puis chargement de la session (permissions, applications, modules, menus).
 *
 * ApiTestCase signe directement un JWT ; ce test vérifie en plus le pare-feu json_login.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class FullIntegrationTest extends ApiTestCase
{
    private const EMAIL = 'login.flow@example.com';
    private const PASSWORD = 'LoginFlow123!';

    private function ensureLoginUser(): void
    {
        if ($this->em->getRepository(User::class)->findOneBy(['email' => self::EMAIL])) {
            return;
        }

        $user = (new User())
            ->setEmail(self::EMAIL)
            ->setUsername('login_flow')
            ->setFirstName('Login')
            ->setLastName('Flow')
            ->setUserType(UserType::ADMIN)
            ->setDefaultCompany($this->company);
        $user->addAuthorizedCompany($this->company);
        $hasher = static::getContainer()->get(UserPasswordHasherInterface::class);
        $user->setPassword($hasher->hashPassword($user, self::PASSWORD));

        $this->em->persist($user);
        $this->em->flush();
    }

    private function login(string $password): ?string
    {
        $this->client->request(
            'POST',
            '/api/login',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['email' => self::EMAIL, 'password' => $password])
        );

        return $this->json()['token'] ?? null;
    }

    public function testLoginWithWrongPasswordIsRejected(): void
    {
        $this->ensureLoginUser();

        self::assertNull($this->login('wrong-password'));
        self::assertSame(401, $this->status());
    }

    public function testLoginThenLoadSession(): void
    {
        $this->ensureLoginUser();
        $token = $this->login(self::PASSWORD);
        self::assertNotNull($token, 'La connexion doit retourner un JWT.');

        $this->requestAs($token, 'GET', '/api/me/permissions');
        $this->assertStatus(200, 'GET /api/me/permissions');
        $me = $this->json();
        self::assertSame('login_flow', $me['user']['username']);
        self::assertSame('Login', $me['user']['firstName']);
        self::assertSame(self::EMAIL, $me['user']['email']);
        self::assertSame((string) $this->company->getId(), (string) $me['user']['defaultCompany']['id']);

        foreach (['/api/apps', '/api/modules', '/api/modules/crm/menus', '/api/modules/hr/menus', '/api/companies', '/api/departments'] as $uri) {
            $this->requestAs($token, 'GET', $uri);
            $this->assertStatus(200, 'GET '.$uri);
        }
    }

    public function testProtectedEndpointsRequireAuthentication(): void
    {
        foreach (['/api/me/permissions', '/api/companies', '/api/modules', '/api/apps'] as $uri) {
            $this->client->request('GET', $uri, server: ['HTTP_ACCEPT' => 'application/json']);
            self::assertSame(401, $this->status(), $uri);
        }
    }
}
