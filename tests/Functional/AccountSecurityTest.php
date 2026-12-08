<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\Company;
use App\Entity\User;
use App\Shared\Enum\UserType;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Sécurité des comptes : mot de passe oublié, règle de robustesse, limitation
 * des tentatives, compte désactivé, révocation des sessions, droits sur la
 * gestion des utilisateurs.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class AccountSecurityTest extends ApiTestCase
{
    private const PASSWORD = 'Baobab-Lagune-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        // Compteurs d'échecs de connexion remis à zéro : tous les tests
        // viennent de la même adresse.
        static::getContainer()->get('cache.app')->clear();
    }

    private function account(UserType $type = UserType::USER, string $password = self::PASSWORD, bool $active = true): User
    {
        $company = $this->em->getRepository(Company::class)->find($this->company->getId());
        $uid = bin2hex(random_bytes(4));
        $user = (new User())->setEmail("compte.{$uid}@example.com")->setUsername("compte_{$uid}")
            ->setFirstName('Aya')->setLastName('Koffi')->setUserType($type)->setPassword('x')->setDefaultCompany($company);
        $user->addAuthorizedCompany($company);
        $user->setIsActive($active);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    private function login(string $email, string $password): int
    {
        $this->client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => $password]));

        return $this->client->getResponse()->getStatusCode();
    }

    private function post(string $uri, array $payload): int
    {
        $this->client->request('POST', $uri, server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'fr'], content: json_encode($payload));

        return $this->client->getResponse()->getStatusCode();
    }

    public function testMotDePasseOublieDeBoutEnBout(): void
    {
        $user = $this->account();
        $oldToken = $this->tokenFor($user);
        sleep(1); // le jeton ancien doit précéder le changement d'au moins une seconde

        self::assertSame(204, $this->post('/system/password/forgot', ['email' => 'inconnu@example.com']), 'Même réponse pour une adresse inconnue');
        self::assertEmailCount(0);

        self::assertSame(204, $this->post('/system/password/forgot', ['email' => strtoupper($user->getEmail())]));
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'To', $user->getEmail());
        self::assertMatchesRegularExpression('#/reset-password\?token=([\w-]+)#', $email->getHtmlBody());
        preg_match('#/reset-password\?token=([\w-]+)#', $email->getHtmlBody(), $m);
        $token = $m[1];

        $this->em->clear();
        $stored = $this->em->getRepository(User::class)->find($user->getId());
        self::assertNotSame($token, $stored->getResetTokenHash(), 'Seule l\'empreinte du jeton est conservée');

        self::assertSame(400, $this->post('/system/password/reset', ['token' => $token, 'password' => 'motdepasse']), 'Mot de passe trop faible');
        self::assertArrayHasKey('password', $this->json()['violations']);
        self::assertSame(400, $this->post('/system/password/reset', ['token' => 'faux', 'password' => 'Nouveau-Secret-2026!']));

        self::assertSame(204, $this->post('/system/password/reset', ['token' => $token, 'password' => 'Nouveau-Secret-2026!']));
        self::assertSame(400, $this->post('/system/password/reset', ['token' => $token, 'password' => 'Encore-Autre-2026!']), 'Jeton à usage unique');

        $this->requestAs($oldToken, 'GET', '/api/me/permissions');
        self::assertSame(401, $this->status(), 'Les sessions ouvertes avant le changement sont fermées');

        self::assertSame(401, $this->login($user->getEmail(), self::PASSWORD), 'Ancien mot de passe refusé');
        self::assertSame(200, $this->login($user->getEmail(), 'Nouveau-Secret-2026!'));
    }

    public function testLesTentativesDeConnexionSontLimitees(): void
    {
        $user = $this->account();
        for ($i = 0; $i < 5; ++$i) {
            self::assertSame(401, $this->login($user->getEmail(), 'mauvais'));
        }
        self::assertSame(429, $this->login($user->getEmail(), self::PASSWORD), 'Bloqué même avec le bon mot de passe');
        self::assertStringContainsString('15', (string) ($this->json()['message'] ?? ''));
    }

    public function testUnCompteDesactiveNeSeConnectePlus(): void
    {
        $user = $this->account(active: false);
        self::assertSame(403, $this->login($user->getEmail(), self::PASSWORD));
        self::assertSame('account_disabled', $this->json()['error'] ?? null);

        $this->requestAs($this->tokenFor($user), 'GET', '/api/me/permissions');
        self::assertContains($this->status(), [401, 403], 'Un jeton existant cesse d\'être accepté');
    }

    public function testUnUtilisateurOrdinaireNeGerePasLesComptes(): void
    {
        $user = $this->account();
        $other = $this->account();
        $token = $this->tokenFor($user);

        $this->requestAs($token, 'POST', '/api/users/create', ['email' => 'pirate@example.com', 'username' => 'pirate', 'firstName' => 'P', 'lastName' => 'P', 'password' => 'Pirate-Admin-2026!', 'userType' => 'admin']);
        self::assertSame(403, $this->status(), 'Création de compte refusée');

        $this->requestAs($token, 'POST', '/api/users/'.$other->getId().'/change-password', ['newPassword' => 'Pirate-Admin-2026!']);
        self::assertSame(403, $this->status(), 'Mot de passe d\'un autre refusé');

        $this->requestAs($token, 'DELETE', '/api/users/'.$other->getId());
        self::assertSame(403, $this->status(), 'Suppression refusée');

        // Son propre mot de passe : avec le mot de passe actuel, et selon la règle.
        $this->requestAs($token, 'POST', '/api/users/'.$user->getId().'/change-password', ['currentPassword' => 'faux', 'newPassword' => 'Nouveau-Secret-2026!']);
        self::assertSame(400, $this->status());
        $this->requestAs($token, 'POST', '/api/users/'.$user->getId().'/change-password', ['currentPassword' => self::PASSWORD, 'newPassword' => '12345678']);
        self::assertSame(400, $this->status(), 'Mot de passe faible refusé');
        $this->requestAs($token, 'POST', '/api/users/'.$user->getId().'/change-password', ['currentPassword' => self::PASSWORD, 'newPassword' => 'Nouveau-Secret-2026!']);
        self::assertSame(204, $this->status());
    }

    public function testLAdministrateurCreeUnCompteAvecUnMotDePasseRobuste(): void
    {
        $company = $this->em->getRepository(Company::class)->find($this->company->getId());
        $uid = bin2hex(random_bytes(3));
        $payload = ['email' => "nouveau.{$uid}@example.com", 'username' => "nouveau_{$uid}", 'firstName' => 'Kouassi', 'lastName' => 'Yao', 'userType' => 'user', 'phone' => '07'.random_int(10000000, 99999999), 'authorizedCompanies' => [(string) $company->getId()], 'defaultCompanyId' => (string) $company->getId()];

        $this->request('POST', '/api/users/create', $payload + ['password' => 'azerty']);
        self::assertSame(400, $this->status());
        self::assertArrayHasKey('password', $this->json()['violations'] ?? []);

        $this->request('POST', '/api/users/create', $payload + ['password' => 'Kouassi-Yao-2026!']);
        $this->assertStatus(201);
        self::assertSame(200, $this->login("nouveau.{$uid}@example.com", 'Kouassi-Yao-2026!'));
    }
}
