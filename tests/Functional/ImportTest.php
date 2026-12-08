<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Shared\Enum\UserType;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Import de données : catalogue, lecture du fichier, vérification sans rien
 * enregistrer, import tout ou rien, mise à jour par clé, document avec lignes
 * et action après import (soldes d'ouverture), droits.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ImportTest extends ApiTestCase
{
    private string $uid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uid = bin2hex(random_bytes(3));
    }

    /** @return array<string, mixed> */
    private function import(array $body): array
    {
        $this->request('POST', '/api/import/run', $body);
        $this->assertStatus(200);

        return $this->json();
    }

    /** @return list<string> noms des clients dont le nom contient le marqueur du test */
    private function customers(): array
    {
        $this->request('GET', '/api/customers?limit=200&sort=createdAt&direction=desc');

        return array_values(array_filter(array_column($this->json()['data'], 'name'), fn (string $n) => str_contains($n, $this->uid)));
    }

    public function testClientsVerificationPuisImportPuisMiseAJour(): void
    {
        $this->request('GET', '/api/import/targets');
        $this->assertStatus(200);
        $targets = array_column($this->json()['data'], null, 'key');
        self::assertTrue($targets['crm:customers']['recommended']);
        self::assertArrayNotHasKey('crm:settings', $targets);
        self::assertArrayNotHasKey('pos:sessions', $targets, 'Les sessions de caisse ne se reprennent pas');
        $type = array_column($targets['crm:customers']['fields'], null, 'name')['type'];
        self::assertContains('individual', array_column($type['options'], 'value'));

        // Le fichier tel qu'Excel l'enregistre en CSV.
        $csv = mb_convert_encoding("Raison sociale;Catégorie;Courriel\nSIT {$this->uid};Entreprise;sit.{$this->uid}@test.ci\nYao {$this->uid};particulier;yao.{$this->uid}@test.ci\nSans courriel {$this->uid};Entreprise;\nMauvais {$this->uid};Coopérative;m.{$this->uid}@test.ci\n", 'Windows-1252', 'UTF-8');
        $path = tempnam(sys_get_temp_dir(), 'imp');
        file_put_contents($path, $csv);
        $this->client->request('POST', '/api/import/parse', files: ['file' => new UploadedFile($path, 'clients.csv', 'text/csv', null, true)], server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($this->admin)]);
        $this->assertStatus(200);
        $rows = $this->json()['rows'];
        self::assertSame(['Raison sociale', 'Catégorie', 'Courriel'], $rows[0]);
        $data = array_slice($rows, 1);

        $plan = ['fields' => ['name' => ['column' => 0], 'type' => ['column' => 1], 'email' => ['column' => 2]]];
        $check = $this->import(['target' => 'crm:customers', 'plan' => $plan, 'rows' => $data, 'dryRun' => true, 'firstRow' => 2]);
        self::assertFalse($check['ok']);
        self::assertSame(2, $check['errorCount'], json_encode($check['errors']));
        self::assertSame([4, 5], array_column($check['errors'], 'row'), 'Numéros de ligne du fichier');
        self::assertSame(['email', 'type'], array_column($check['errors'], 'field'));
        self::assertSame(2, $check['errors'][0]['column']);
        self::assertSame([], $this->customers(), 'Une vérification n\'enregistre rien');

        // Une ligne refusée : rien n'est enregistré (tout ou rien).
        $failed = $this->import(['target' => 'crm:customers', 'plan' => $plan, 'rows' => $data, 'dryRun' => false]);
        self::assertFalse($failed['saved']);
        self::assertSame([], $this->customers());

        $good = array_slice($data, 0, 2);
        $saved = $this->import(['target' => 'crm:customers', 'plan' => $plan, 'rows' => $good, 'dryRun' => false, 'fileName' => 'clients.csv']);
        self::assertTrue($saved['saved']);
        self::assertSame(2, $saved['created']);
        self::assertEqualsCanonicalizing(["SIT {$this->uid}", "Yao {$this->uid}"], $this->customers());

        // Même fichier, rapproché par courriel : mise à jour, pas de doublon.
        $good[0][0] = "SIT Côte d'Ivoire {$this->uid}";
        $again = $this->import(['target' => 'crm:customers', 'plan' => $plan + ['matchBy' => 'email'], 'rows' => $good, 'dryRun' => false]);
        self::assertSame([0, 2], [$again['created'], $again['updated']]);
        self::assertEqualsCanonicalizing(["SIT Côte d'Ivoire {$this->uid}", "Yao {$this->uid}"], $this->customers());

        // Tracé au journal d'audit.
        $this->request('GET', '/api/audit?limit=5&action=import');
        self::assertContains('crm:customers', array_column($this->json()['data'], 'entityType'));

        // Modèle à remplir.
        $this->client->request('GET', '/api/import/template?target=crm:customers', server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($this->admin)]);
        $this->assertStatus(200);
        self::assertStringContainsString('Name *;Type *;Email *', (string) $this->client->getInternalResponse()->getContent());
    }

    public function testSoldesDOuvertureEcritureAvecLignesPuisValidation(): void
    {
        $this->request('GET', '/api/accounting/accounts?limit=500');
        $codes = array_column($this->json()['data'], 'code');
        $find = static fn (string $prefix) => current(array_filter($codes, static fn ($c) => str_starts_with((string) $c, $prefix)));
        [$bank, $cash, $capital] = [$find('521'), $find('571'), $find('101')];
        self::assertNotFalse($bank);

        $target = 'accounting:entries';
        $plan = [
            'fields' => ['journalId' => ['value' => 'OD'], 'entryDate' => ['value' => '02/01/2026'], 'label' => ['column' => 1]],
            'groupBy' => 0,
            'lines' => ['accountId' => ['column' => 2], 'label' => ['column' => 1], 'debit' => ['column' => 3], 'credit' => ['column' => 4]],
            'after' => '/api/accounting/entries/{id}/post',
        ];
        $rows = [
            ['1', "Ouverture {$this->uid}", $bank, '1 500 000', ''],
            ['1', "Ouverture {$this->uid}", $cash, '250 000,00', ''],
            ['1', "Ouverture {$this->uid}", $capital, '', '1 750 000'],
            ['2', "Déséquilibrée {$this->uid}", $bank, '100', ''],
            ['2', "Déséquilibrée {$this->uid}", $capital, '', '90'],
        ];

        // La seconde pièce ne s'équilibre pas : la validation la refuse, rien n'est enregistré.
        $failed = $this->import(['target' => $target, 'plan' => $plan, 'rows' => $rows, 'dryRun' => false]);
        self::assertFalse($failed['saved']);
        self::assertSame(5, $failed['errors'][0]['row'], 'Erreur rattachée à la première ligne de la pièce');
        $this->request('GET', '/api/accounting/entries?q='.$this->uid);
        self::assertSame([], $this->json()['data']);

        $saved = $this->import(['target' => $target, 'plan' => $plan, 'rows' => array_slice($rows, 0, 3), 'dryRun' => false]);
        self::assertTrue($saved['saved'], json_encode($saved['errors']));
        self::assertSame([1, 3, 1], [$saved['created'], $saved['lines'], $saved['actions']]);
        $this->request('GET', '/api/accounting/entries?q='.$this->uid);
        $entry = $this->json()['data'][0];
        self::assertSame('posted', $entry['status']);
        self::assertEquals(1750000, $entry['totalDebit']);
        self::assertSame('2026-01-02', substr((string) $entry['entryDate'], 0, 10));

        // Colonne de regroupement oubliée : signalé avant toute écriture.
        unset($plan['groupBy']);
        $missing = $this->import(['target' => $target, 'plan' => $plan, 'rows' => $rows, 'dryRun' => true]);
        self::assertSame(0, $missing['errors'][0]['row']);
        self::assertSame(0, $missing['created']);
    }

    public function testDroits(): void
    {
        $company = $this->company;
        $user = (new User())->setEmail("imp.{$this->uid}@example.com")->setUsername("imp_{$this->uid}")
            ->setFirstName('Ines')->setLastName('Import')->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($company);
        $user->addAuthorizedCompany($company);
        $this->em->persist($user);
        $this->em->flush();
        $token = $this->tokenFor($user);

        $this->requestAs($token, 'GET', '/api/import/targets');
        $this->assertStatus(403);

        // Import ouvert, mais le CRM en lecture seule : pas d'import de clients.
        $this->request('PUT', '/api/users/'.$user->getId().'/access', ['modules' => ['admin' => 'WRITE', 'crm' => 'READ', 'hr' => 'WRITE']]);
        $this->assertStatus(200);
        $this->requestAs($token, 'GET', '/api/import/targets');
        $this->assertStatus(200);
        $keys = array_column($this->json()['data'], 'key');
        self::assertContains('hr:departments', $keys);
        self::assertNotContains('crm:customers', $keys);
        $this->requestAs($token, 'POST', '/api/import/run', ['target' => 'crm:customers', 'plan' => ['fields' => ['name' => ['column' => 0]]], 'rows' => [['X']], 'dryRun' => true]);
        $this->assertStatus(404);

        // Là où il écrit, l'import passe par ses propres droits.
        $this->requestAs($token, 'POST', '/api/import/run', ['target' => 'hr:departments', 'plan' => ['fields' => ['name' => ['column' => 0], 'managerId' => ['column' => 1]]], 'rows' => [["Logistique {$this->uid}", $user->getUsername()]], 'dryRun' => false]);
        $this->assertStatus(200);
        self::assertTrue($this->json()['saved'], json_encode($this->json()['errors']));
    }
}
