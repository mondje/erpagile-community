<?php

declare(strict_types=1);

namespace App\Tests\Functional\Crm;

use App\Tests\Functional\ApiTestCase;

/**
 * Les filtres de l'écran Contacts (recherche, client, poste, dates, tri) sont
 * réellement appliqués par l'API, export compris.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ContactFiltersTest extends ApiTestCase
{
    public function testRechercheClientPosteDatesEtTri(): void
    {
        $s = bin2hex(random_bytes(4));
        $customer = $this->createRecord('/api/customers', ['name' => 'Clinique '.$s, 'type' => 'company', 'email' => "clinique-{$s}@tests.local"]);
        $other = $this->createRecord('/api/customers', ['name' => 'Banque '.$s, 'type' => 'company', 'email' => "banque-{$s}@tests.local"]);
        $contact = fn (string $customerId, string $first, string $position) => $this->createRecord('/api/contacts', [
            'customerId' => $customerId, 'firstName' => $first, 'lastName' => 'Filtre '.$s, 'email' => strtolower($first)."-{$s}@tests.local", 'position' => $position,
        ]);
        $contact($customer, 'Zoé', 'Directrice des achats');
        $contact($customer, 'Adama', 'Comptable');
        $contact($other, 'Mariam', 'Directrice générale');

        $names = function (string $query): array {
            $this->request('GET', '/api/contacts?limit=50&'.$query);
            $this->assertStatus(200, $query);

            return array_column($this->json()['data'], 'firstName');
        };

        self::assertSame(['Adama', 'Mariam', 'Zoé'], $names("q={$s}&sort=email&direction=asc"));
        self::assertSame(['Zoé', 'Mariam', 'Adama'], $names("q={$s}&sort=email&direction=desc"));
        self::assertEqualsCanonicalizing(['Zoé', 'Adama'], $names("customerId={$customer}"));
        self::assertCount(1, $names("q=banque%20{$s}"), 'Recherche sur le nom du client');
        self::assertSame(['Mariam', 'Zoé'], $names("q={$s}&position=directrice&sort=email&direction=asc"));
        self::assertCount(0, $names("q={$s}&createdFrom=".date('Y-m-d', strtotime('+1 day'))));
        self::assertCount(3, $names("q={$s}&createdTo=".date('Y-m-d')), 'Créés aujourd\'hui inclus');

        $this->request('GET', "/api/contacts?q={$s}&export=true");
        self::assertSame(3, $this->json()['meta']['total']);
        self::assertCount(3, $this->json()['data'], 'Export : toute la sélection, pas une page');
    }
}
