<?php

declare(strict_types=1);

namespace App\Tests\Functional;

/**
 * Une saisie que la base refuserait (champ obligatoire vide, texte trop long,
 * doublon) revient en message par champ, jamais en erreur 500.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SchemaGuardTest extends ApiTestCase
{
    public function testChampObligatoireEtLongueurSignalesParChamp(): void
    {
        $s = bin2hex(random_bytes(3));
        $this->request('POST', '/api/contacts/create', ['firstName' => 'Sans', 'lastName' => 'Client '.$s, 'email' => "sans-{$s}@tests.local"]);
        $this->assertStatus(400, 'Contact sans client');
        self::assertSame(['This field is required.'], $this->json()['violations']['customer'] ?? null);

        $customer = $this->createRecord('/api/customers', ['name' => 'Client '.$s, 'type' => 'company', 'email' => "client-{$s}@tests.local"]);
        $this->request('POST', '/api/contacts/create', ['customerId' => $customer, 'firstName' => 'Long', 'lastName' => 'Tel '.$s, 'email' => "long-{$s}@tests.local", 'phone' => str_repeat('9', 40)]);
        $this->assertStatus(400, 'Téléphone trop long');
        self::assertStringContainsString('20', $this->json()['violations']['phone'][0] ?? '');

        // Moteur de ressources : même contrôle, rattaché au champ saisi.
        $this->request('POST', '/api/project/projects/create', ['name' => str_repeat('P', 400)]);
        $this->assertStatus(400, 'Nom de projet trop long');
        self::assertArrayHasKey('name', $this->json()['violations']);
    }

    public function testDoublonRefuseSansErreurInterne(): void
    {
        $phone = '+225 01 '.random_int(10, 99).' '.random_int(10, 99).' '.random_int(10, 99);
        $lead = ['firstName' => 'Doublon', 'lastName' => bin2hex(random_bytes(3)), 'phone' => $phone, 'status' => 'new'];
        $this->request('POST', '/api/crm/leads/create', $lead + ['email' => 'd1-'.bin2hex(random_bytes(3)).'@tests.local']);
        self::assertContains($this->status(), [200, 201]);
        $this->request('POST', '/api/crm/leads/create', $lead + ['email' => 'd2-'.bin2hex(random_bytes(3)).'@tests.local']);
        self::assertContains($this->status(), [400, 409], (string) $this->client->getResponse()->getContent());
        self::assertArrayNotHasKey('trace', $this->json() ?? []);
    }
}
