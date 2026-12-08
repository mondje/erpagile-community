<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Shared\Enum\UserType;

/**
 * Journal d'audit : créations, modifications (avant → après) et suppressions
 * tracées avec leur auteur, secrets jamais écrits, connexions tracées,
 * journal en lecture seule et réservé à l'administration.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class AuditTrailTest extends ApiTestCase
{
    /** @return list<array<string, mixed>> */
    private function entries(string $query): array
    {
        $this->request('GET', '/api/audit?limit=100&'.$query);
        $this->assertStatus(200);

        return $this->json()['data'];
    }

    public function testLesEcrituresSontTraceesAvecLeurAuteurEtLeursChangements(): void
    {
        $uid = bin2hex(random_bytes(4));
        $id = $this->createRecord('/api/customers', ['name' => 'Client audit '.$uid, 'type' => 'company', 'email' => "audit-{$uid}@tests.local"]);

        $this->request('PATCH', '/api/customers/'.$id, ['name' => 'Client audité '.$uid]);
        self::assertContains($this->status(), [200, 204]);
        $this->request('DELETE', '/api/customers/'.$id);
        self::assertContains($this->status(), [200, 204]);

        $entries = $this->entries('entityId='.$id);
        $byAction = array_column($entries, null, 'action');
        self::assertArrayHasKey('create', $byAction);
        self::assertArrayHasKey('update', $byAction);
        self::assertArrayHasKey('delete', $byAction);
        self::assertSame('admin.tests@example.com', $byAction['create']['userLabel']);
        self::assertSame('Customer', $byAction['update']['entityType']);
        self::assertStringContainsString('Client audit '.$uid.' → Client audité '.$uid, (string) $byAction['update']['summary']);

        $this->request('GET', '/api/audit/'.$byAction['update']['id']);
        $this->assertStatus(200);
        self::assertSame(['Client audit '.$uid, 'Client audité '.$uid], $this->json()['changes']['name']);

        // Lecture seule.
        $this->request('DELETE', '/api/audit/'.$byAction['update']['id']);
        self::assertContains($this->status(), [404, 405]);
    }

    public function testLesSecretsNeSontJamaisEcritsEtLesConnexionsSontTracees(): void
    {
        $uid = bin2hex(random_bytes(4));
        $email = "secret-{$uid}@tests.local";
        $this->request('POST', '/api/users/create', ['firstName' => 'Aya', 'lastName' => 'Test', 'email' => $email, 'username' => 'secret_'.$uid, 'password' => 'Lagune-Plateau-2026!', 'userType' => 'user']);
        $this->assertStatus(201);
        $userId = $this->json()['id'];

        $this->request('PATCH', '/api/users/'.$userId, ['password' => 'Autre-Lagune-2027!']);
        self::assertContains($this->status(), [200, 204]);

        $this->request('GET', '/api/audit?limit=100&entityId='.$userId);
        $raw = (string) $this->client->getResponse()->getContent();
        self::assertStringNotContainsString('Lagune', $raw, 'Aucun mot de passe en clair');
        self::assertStringNotContainsString('$2y$', $raw, 'Aucune empreinte de mot de passe');

        // Connexion échouée puis réussie.
        foreach (['mauvais-mot-de-passe', 'Autre-Lagune-2027!'] as $password) {
            $this->client->request('POST', '/api/login', server: ['CONTENT_TYPE' => 'application/json'], content: json_encode(['email' => $email, 'password' => $password]));
        }
        $logins = array_column($this->entries('q='.urlencode($email)), 'action');
        self::assertContains('login_failed', $logins);
        self::assertContains('login', $logins);
    }

    public function testLeJournalEstReserveALAdministration(): void
    {
        $company = $this->company;
        $uid = bin2hex(random_bytes(4));
        $user = (new User())->setEmail("lecteur.{$uid}@example.com")->setUsername("lecteur_{$uid}")
            ->setFirstName('Koffi')->setLastName('Test')->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($company);
        $user->addAuthorizedCompany($company);
        $this->em->persist($user);
        $this->em->flush();

        // Lecture des utilisateurs (niveau Lecture de l'administration) : pas le journal.
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => ['admin' => 'READ']]);
        $this->assertStatus(200);
        $this->requestAs($this->tokenFor($user), 'GET', '/api/audit');
        self::assertSame(403, $this->status());
    }
}
