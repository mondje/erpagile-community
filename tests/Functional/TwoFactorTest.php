<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Security\TwoFactor\Totp;
use App\Security\TwoFactor\TwoFactor;
use App\Shared\Enum\UserType;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Double authentification : mise en place (secret, QR code, premier code,
 * codes de secours), connexion en deux temps (aucun jeton avant le code),
 * code de secours consommé, code rejoué refusé, désactivation par mot de
 * passe, exigence pour les administrateurs.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class TwoFactorTest extends ApiTestCase
{
    private const PASSWORD = 'Motdepasse-2fa-9!';

    private function account(UserType $type = UserType::USER): User
    {
        $uid = bin2hex(random_bytes(3));
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $company = $em->find(\App\Entity\Company::class, $this->company->getId());
        $user = (new User())->setEmail("deuxf.{$uid}@example.com")->setUsername("deuxf_{$uid}")->setFirstName('Deux')->setLastName('Facteurs')
            ->setUserType($type)->setPassword('x')->setDefaultCompany($company);
        $user->setPassword(static::getContainer()->get(UserPasswordHasherInterface::class)->hashPassword($user, self::PASSWORD));
        $user->addAuthorizedCompany($company);
        $em->persist($user);
        $em->flush();

        return $user;
    }

    private function fresh(User $user): User
    {
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $em->clear();

        return $em->find(User::class, $user->getId());
    }

    private function post(string $uri, array $payload, ?User $as = null): array
    {
        $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'fr'];
        if (null !== $as) {
            $server['HTTP_AUTHORIZATION'] = 'Bearer '.$this->tokenFor($as);
        }
        $this->client->request('POST', $uri, server: $server, content: json_encode($payload));

        return json_decode((string) $this->client->getResponse()->getContent(), true) ?? [];
    }

    public function testMiseEnPlaceEtConnexionEnDeuxTemps(): void
    {
        $user = $this->account();
        $email = $user->getEmail();

        // Sans double authentification : jeton direct.
        self::assertArrayHasKey('token', $this->post('/api/login', ['email' => $email, 'password' => self::PASSWORD]));

        $setup = $this->post('/api/me/2fa/setup', [], $user);
        $this->assertStatus(200);
        self::assertStringStartsWith('otpauth://totp/ERP%20Agile:', $setup['uri']);
        self::assertStringStartsWith('data:image/svg+xml', $setup['qr']);
        $this->post('/api/me/2fa/enable', ['code' => '000000'], $user);
        self::assertSame(422, $this->status());
        $enabled = $this->post('/api/me/2fa/enable', ['code' => Totp::code($setup['secret'], Totp::timestep(time()))], $user);
        $this->assertStatus(200);
        self::assertCount(10, $enabled['recoveryCodes']);
        self::assertMatchesRegularExpression('/^[A-Z2-9]{4}-[A-Z2-9]{4}$/', $enabled['recoveryCodes'][0]);
        $stored = $this->fresh($user);
        self::assertTrue($stored->isTwoFactorEnabled());
        self::assertStringNotContainsString($setup['secret'], (string) $stored->getTotpSecret(), 'Secret chiffré en base');

        // Connexion : un défi, pas de jeton.
        $step = $this->post('/api/login', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertTrue($step['twoFactorRequired']);
        self::assertArrayNotHasKey('token', $step);
        $this->post('/api/login/2fa', ['challenge' => $step['challenge'], 'code' => '123456']);
        self::assertSame(401, $this->status());
        $this->post('/api/login/2fa', ['challenge' => 'inconnu-'.bin2hex(random_bytes(20)), 'code' => $enabled['recoveryCodes'][0]]);
        self::assertSame(401, $this->status());

        // Code de secours : accepté une fois.
        $done = $this->post('/api/login/2fa', ['challenge' => $step['challenge'], 'code' => strtolower($enabled['recoveryCodes'][0])]);
        $this->assertStatus(200);
        self::assertArrayHasKey('token', $done);
        $again = $this->post('/api/login', ['email' => $email, 'password' => self::PASSWORD]);
        $this->post('/api/login/2fa', ['challenge' => $again['challenge'], 'code' => $enabled['recoveryCodes'][0]]);
        self::assertSame(401, $this->status(), 'Code de secours déjà utilisé');

        // Code de l'application : jamais deux fois le même pas de temps.
        $twoFactor = static::getContainer()->get(TwoFactor::class);
        $stored = $this->fresh($user);
        $later = time() + 30;
        $code = Totp::code($setup['secret'], Totp::timestep($later));
        self::assertTrue($twoFactor->verify($stored, $code, $later));
        self::assertFalse($twoFactor->verify($stored, $code, $later), 'Rejeu refusé');

        // État et désactivation par mot de passe.
        $this->client->request('GET', '/api/me/2fa', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($user)]);
        $status = json_decode((string) $this->client->getResponse()->getContent(), true);
        self::assertTrue($status['enabled']);
        self::assertSame(9, $status['recoveryLeft']);
        $this->post('/api/me/2fa/disable', ['password' => 'mauvais'], $user);
        self::assertSame(422, $this->status());
        $this->post('/api/me/2fa/disable', ['password' => self::PASSWORD], $user);
        $this->assertStatus(200);
        self::assertArrayHasKey('token', $this->post('/api/login', ['email' => $email, 'password' => self::PASSWORD]));
    }

    public function testExigeePourLesAdministrateurs(): void
    {
        $twoFactor = static::getContainer()->get(TwoFactor::class);
        $admin = $this->account(UserType::ADMIN);
        try {
            $this->request('PUT', '/api/system/security', ['requireTwoFactorAdmins' => true]);
            $this->assertStatus(200);
            self::assertTrue($this->json()['requireTwoFactorAdmins']);

            $this->client->request('GET', '/api/me/permissions', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($admin)]);
            self::assertTrue(json_decode((string) $this->client->getResponse()->getContent(), true)['security']['mustSetupTwoFactor']);

            $setup = $this->post('/api/me/2fa/setup', [], $admin);
            $this->post('/api/me/2fa/enable', ['code' => Totp::code($setup['secret'], Totp::timestep(time()))], $admin);
            $this->assertStatus(200);
            $this->post('/api/me/2fa/disable', ['password' => self::PASSWORD], $admin);
            self::assertSame(422, $this->status(), 'Exigée : ne se désactive pas');

            $user = $this->account();
            $this->client->request('PUT', '/api/system/security', server: ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($user)], content: '{"requireTwoFactorAdmins":false}');
            self::assertSame(403, $this->status());
        } finally {
            $twoFactor->setRequiredForAdmins(false);
        }
    }
}
