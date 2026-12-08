<?php

declare(strict_types=1);

namespace App\Tests\Functional\Pos;

use App\Tests\Functional\ApiTestCase;

/**
 * Caisse de bout en bout : ouverture (une seule session par caisse), vente au
 * comptoir avec monnaie rendue, encaissement verrouillé, remboursement
 * plafonné, mouvements d'espèces, fermeture avec écart, rapports X et Z,
 * réouverture, comptabilisation équilibrée, ticket et tableau de bord.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PosTest extends ApiTestCase
{
    private string $uid;

    protected function setUp(): void
    {
        parent::setUp();
        $this->uid = strtoupper(bin2hex(random_bytes(3)));
    }

    /** @param array<string, mixed> $payload */
    private function call(string $method, string $uri, array $payload = [], int $expected = 200, string $context = ''): array
    {
        $this->request($method, $uri, 'GET' === $method ? null : $payload);
        $this->assertStatus($expected, $context ?: "{$method} {$uri}");

        return $this->json() ?? [];
    }

    private int $registers = 0;

    private function register(float $float = 20000): string
    {
        $n = ++$this->registers;

        return $this->createRecord('/api/pos/registers', ['name' => "Bar {$this->uid} {$n}", 'code' => "B{$this->uid}{$n}", 'defaultFloat' => $float, 'paperWidth' => 80, 'receiptFooter' => 'À bientôt']);
    }

    private function open(string $register, ?float $float = null): array
    {
        return $this->call('POST', '/api/pos/sessions/create', ['registerId' => $register] + (null === $float ? [] : ['openingFloat' => $float]), 201, 'Ouverture');
    }

    public function testCaisseRegistreParDefautCreeALInstallation(): void
    {
        $registers = $this->call('GET', '/api/pos/registers?limit=200')['data'];
        self::assertContains('MAIN', array_column($registers, 'code'));
    }

    public function testSessionCompleteDuComptoirALaComptabilite(): void
    {
        $register = $this->register(20000);
        $session = $this->open($register);
        self::assertStringStartsWith('CS-', $session['number']);
        self::assertSame('open', $session['status']);
        self::assertEquals(20000, $session['openingFloat'], 'Fond habituel de la caisse repris');

        // Une seule session ouverte par caisse.
        $this->call('POST', '/api/pos/sessions/create', ['registerId' => $register], 400, 'Deuxième ouverture refusée');
        self::assertArrayHasKey('registerId', $this->json()['violations']);

        $current = $this->call('GET', '/api/pos/sessions/current?registerId='.$register);
        self::assertSame($session['id'], $current['id']);

        // Vente au comptoir en espèces : 10 000 remis pour 7 500, 2 500 rendus.
        $sale = $this->call('POST', '/api/pos/payments/create', ['sessionId' => $session['id'], 'label' => 'Boissons', 'amount' => 7500, 'method' => 'cash', 'tendered' => 10000, 'taxAmount' => 1144.07], 201, 'Vente comptoir');
        self::assertStringStartsWith('TK-', $sale['number']);
        self::assertEquals(2500, $sale['changeGiven']);
        // Remis insuffisant.
        $this->call('POST', '/api/pos/payments/create', ['sessionId' => $session['id'], 'label' => 'Snack', 'amount' => 5000, 'method' => 'cash', 'tendered' => 2000], 400, 'Remis insuffisant');
        // Carte : le montant remis est ignoré.
        $card = $this->call('POST', '/api/pos/payments/create', ['sessionId' => $session['id'], 'label' => 'Repas', 'amount' => 30000, 'method' => 'card', 'tendered' => 50000, 'reference' => 'AUTH-42'], 201);
        self::assertNull($card['tendered'] ?? null);

        // Montant figé une fois encaissé ; libellé corrigeable.
        $this->call('PUT', '/api/pos/payments/'.$sale['id'], ['amount' => 1], 400, 'Montant verrouillé');
        $this->call('PUT', '/api/pos/payments/'.$sale['id'], ['label' => 'Boissons fraîches'], 200, 'Libellé corrigé');
        $this->call('DELETE', '/api/pos/payments/'.$sale['id'], [], 422, 'Suppression refusée');

        // Remboursement partiel puis plafond.
        $refund = $this->call('POST', '/api/pos/payments/'.$card['id'].'/refund', ['amount' => 10000, 'reason' => 'Plat refusé'], 201, 'Remboursement');
        self::assertSame('refund', $refund['kind']);
        self::assertEquals(-10000, $refund['signedAmount']);
        self::assertSame('card', $refund['method']);
        $this->call('POST', '/api/pos/payments/'.$card['id'].'/refund', ['amount' => 25000], 422, 'Au-delà du remboursable');
        $this->call('POST', '/api/pos/payments/'.$refund['id'].'/refund', [], 422, 'Remboursement d\'un remboursement');

        // Mouvements : retrait de 5 000 (remise en banque), dépense de 1 000.
        $this->call('POST', '/api/pos/sessions/'.$session['id'].'/lines', ['type' => 'withdrawal', 'amount' => 5000, 'reason' => 'Remise en banque'], 201, 'Retrait');
        $this->call('POST', '/api/pos/sessions/'.$session['id'].'/lines', ['type' => 'expense', 'amount' => 1000, 'reason' => 'Glace'], 201, 'Dépense');

        $live = $this->call('GET', '/api/pos/sessions/'.$session['id']);
        self::assertEquals(37500, $live['totalSales']);
        self::assertEquals(10000, $live['totalRefunds']);
        self::assertEquals(27500, $live['netSales']);
        self::assertEquals(7500, $live['cashSales']);
        self::assertEquals(21500, $live['expectedCashNow'], '20 000 + 7 500 − 5 000 − 1 000');
        $byMethod = array_column($live['byMethod'], 'amount', 'method');
        self::assertEquals(20000, $byMethod['card']);

        // Rapport X pendant la session.
        $this->request('GET', '/api/pos/sessions/'.$session['id'].'/report');
        $this->assertStatus(200, 'Rapport X');
        self::assertStringStartsWith('%PDF', (string) $this->client->getResponse()->getContent());

        // Fermeture : 21 000 comptés, 500 manquants.
        $this->call('POST', '/api/pos/sessions/'.$session['id'].'/close', [], 400, 'Comptage obligatoire');
        $closed = $this->call('POST', '/api/pos/sessions/'.$session['id'].'/close', ['countedCash' => 21000, 'closingNotes' => 'Pièce manquante'], 200, 'Fermeture');
        self::assertSame('closed', $closed['status']);
        self::assertEquals(21500, $closed['expectedCash']);
        self::assertEquals(-500, $closed['difference']);
        $this->call('POST', '/api/pos/payments/create', ['sessionId' => $session['id'], 'label' => 'Tard', 'amount' => 100, 'method' => 'cash'], 400, 'Session fermée');
        $this->call('POST', '/api/pos/sessions/'.$session['id'].'/lines', ['type' => 'deposit', 'amount' => 100, 'reason' => 'x'], 422, 'Mouvement refusé');

        // Rouverte puis refermée : le comptage est refait.
        $reopened = $this->call('POST', '/api/pos/sessions/'.$session['id'].'/reopen', [], 200, 'Réouverture');
        self::assertNull($reopened['difference'] ?? null);
        $this->call('POST', '/api/pos/sessions/'.$session['id'].'/close', ['countedCash' => 21000], 200);

        $this->request('GET', '/api/pos/sessions/'.$session['id'].'/report?lang=en');
        $this->assertStatus(200, 'Rapport Z');

        // Comptabilisation : écriture équilibrée dans le journal de caisse.
        $posted = $this->call('POST', '/api/pos/sessions/'.$session['id'].'/post', [], 200, 'Comptabilisation');
        self::assertSame('posted', $posted['status']);
        self::assertNotNull($posted['journalReference']);
        $entries = $this->call('GET', '/api/accounting/entries?q='.urlencode((string) $posted['journalReference']))['data'];
        self::assertNotEmpty($entries);
        $entry = $this->call('GET', '/api/accounting/entries/'.$entries[0]['id']);
        $debit = array_sum(array_column($entry['lines'], 'debit'));
        $credit = array_sum(array_column($entry['lines'], 'credit'));
        self::assertEqualsWithDelta($debit, $credit, 0.01, 'Écriture équilibrée');
        self::assertEqualsWithDelta(1144.07, array_sum(array_map(static fn (array $l) => str_starts_with((string) ($l['account']['code'] ?? ''), '443') ? $l['credit'] - $l['debit'] : 0, $entry['lines'])), 0.01, 'TVA collectée');
        $this->call('POST', '/api/pos/sessions/'.$session['id'].'/post', [], 422, 'Déjà comptabilisée');
        $this->call('POST', '/api/pos/sessions/'.$session['id'].'/reopen', [], 422, 'Comptabilisée : plus de réouverture');

        // Ticket du remboursement.
        $this->request('GET', '/api/pos/payments/'.$refund['id'].'/receipt');
        $this->assertStatus(200, 'Ticket');
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
    }

    public function testRegistreSansSessionEtTableauDeBord(): void
    {
        $register = $this->register();
        $this->request('GET', '/api/pos/sessions/current?registerId='.$register);
        $this->assertStatus(204, 'Pas de session ouverte');

        $session = $this->open($register, 0);
        $this->call('POST', '/api/pos/payments/create', ['sessionId' => $session['id'], 'label' => 'Glace', 'amount' => 1500, 'method' => 'mobile_money'], 201);

        $dashboard = $this->call('GET', '/api/pos/dashboard');
        foreach (['salesToday', 'paymentsToday', 'averageTicketToday', 'openSessions', 'daily', 'byMethod', 'bySource', 'byHour', 'monthly', 'byRegister', 'currency'] as $key) {
            self::assertArrayHasKey($key, $dashboard);
        }
        self::assertGreaterThanOrEqual(1500, $dashboard['salesToday']);
        self::assertCount(14, $dashboard['daily']);

        // Une session vide se ferme et se comptabilise sans écriture.
        $empty = $this->open($this->register());
        $this->call('POST', '/api/pos/sessions/'.$empty['id'].'/close', ['countedCash' => 20000], 200);
        $posted = $this->call('POST', '/api/pos/sessions/'.$empty['id'].'/post', [], 200);
        self::assertSame('posted', $posted['status']);
        self::assertNull($posted['journalReference'] ?? null);

        $this->call('POST', '/api/pos/sessions/'.$session['id'].'/close', ['countedCash' => 0], 200);
    }
}
