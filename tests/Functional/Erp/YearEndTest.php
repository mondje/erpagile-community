<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Tests\Functional\ApiTestCase;

/**
 * Fin d'exercice : lettrage des tiers, verrouillage des périodes, clôture avec
 * écriture de solde des comptes de résultat et à-nouveaux.
 *
 * Chaque test travaille dans sa propre société, sur un exercice passé, pour ne
 * rien figer des données des autres tests.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class YearEndTest extends ApiTestCase
{
    private string $query = '';

    /** @var array<string, string> */
    private array $scope = [];

    private function call(string $method, string $uri, array $payload = [], int $expected = 200): array
    {
        $separator = str_contains($uri, '?') ? '&' : '?';
        $this->request($method, $uri.('GET' === $method ? $separator.ltrim($this->query, '?') : ''), 'GET' === $method ? null : $this->scope + $payload);
        $this->assertStatus($expected, "{$method} {$uri}");

        return $this->json() ?? [];
    }

    private function company(): void
    {
        $uid = bin2hex(random_bytes(3));
        $company = $this->call('POST', '/api/companies/create', ['name' => 'Clôture '.$uid, 'countryCode' => 'CI'], 201);
        $this->scope = ['companyId' => $company['id']];
        $this->query = '?companyId='.$company['id'];
    }

    /** Facture client de 118 000 TTC (100 000 HT, TVA 18 %), comptabilisée. */
    private function invoice(string $date, string $customer): array
    {
        $invoice = $this->call('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => $date], 201);
        $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/lines", ['description' => 'Prestation', 'quantity' => 1, 'unitPrice' => 100000, 'taxRate' => 18], 201);

        return $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/post");
    }

    private function pay(array $invoice, float $amount, string $date): void
    {
        $bank = array_column($this->call('GET', '/api/accounting/journals')['data'], 'id', 'code')['BNQ'];
        $this->call('POST', '/api/accounting/payments/create', ['invoiceId' => $invoice['id'], 'journalId' => $bank, 'paymentDate' => $date, 'method' => 'bank_transfer', 'amount' => $amount], 201);
    }

    private function customer(): string
    {
        $uid = bin2hex(random_bytes(3));

        return $this->call('POST', '/api/customers/create', ['name' => 'Client '.$uid, 'email' => $uid.'@exemple.ci', 'type' => 'company'], 201)['id'];
    }

    /** @return array<string, array<string, mixed>> lignes de lettrage du compte clients, par partenaire */
    private function receivableLines(string $state): array
    {
        $accounts = array_column($this->call('GET', '/api/accounting/reconciliation/accounts')['data'], 'id', 'code');

        return $this->call('GET', '/api/accounting/reconciliation?accountId='.$accounts['411'].'&state='.$state)['data'];
    }

    public function testUneFactureSoldeeEstLettreeEtLeLettrageManuelSeControle(): void
    {
        $this->company();
        $customer = $this->customer();
        $today = date('Y-m-d');

        $invoice = $this->invoice($today, $customer);
        $this->pay($invoice, 18000, $today);
        self::assertCount(2, $this->receivableLines('open'), 'Paiement partiel : facture et règlement restent ouverts');

        $this->pay($invoice, 100000, $today);
        self::assertSame([], $this->receivableLines('open'), 'Facture soldée : tout est lettré');
        $lettered = $this->receivableLines('reconciled');
        self::assertCount(3, $lettered);
        self::assertCount(1, array_unique(array_column($lettered, 'reconcileCode')), 'Un seul code pour la facture et ses deux règlements');
        $code = $lettered[0]['reconcileCode'];

        // Délettrage puis lettrage manuel.
        $this->call('POST', "/api/accounting/reconciliation/{$code}/undo");
        $open = $this->receivableLines('open');
        self::assertCount(3, $open);
        $ids = array_column($open, 'id');
        $this->call('POST', '/api/accounting/reconciliation', ['lineIds' => array_slice($ids, 0, 2)], 422);
        $this->call('POST', '/api/accounting/reconciliation', ['lineIds' => [$ids[0]]], 422);
        $done = $this->call('POST', '/api/accounting/reconciliation', ['lineIds' => $ids]);
        self::assertSame(3, $done['lines']);
        $this->call('POST', '/api/accounting/reconciliation', ['lineIds' => $ids], 422);
    }

    public function testUnePeriodeVerrouilleeRefuseLesEcritures(): void
    {
        $this->company();
        $customer = $this->customer();
        $year = $this->call('GET', '/api/accounting/fiscal-years')['data'][0];
        self::assertSame(date('Y').'-01-01', substr($year['startDate'], 0, 10), 'Exercice en cours créé avec la société');

        $lock = date('Y').'-01-31';
        $this->call('PATCH', "/api/accounting/fiscal-years/{$year['id']}", ['lockedUntil' => $lock]);

        $invoice = $this->call('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => date('Y').'-01-15'], 201);
        $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/lines", ['description' => 'Prestation', 'quantity' => 1, 'unitPrice' => 1000, 'taxRate' => 0], 201);
        $refused = $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/post", [], 422);
        $translator = static::getContainer()->get('translator');
        self::assertSame($translator->trans('accounting.period.locked', [], 'validators'), $refused['title']);

        $this->call('PATCH', "/api/accounting/fiscal-years/{$year['id']}", ['lockedUntil' => (date('Y') + 1).'-01-15'], 400);
        $this->call('POST', '/api/accounting/fiscal-years/create', ['name' => 'Chevauche', 'startDate' => date('Y').'-06-01', 'endDate' => (date('Y') + 1).'-05-31'], 400);
    }

    public function testLaClotureSoldeLeResultatEtOuvreLExerciceSuivant(): void
    {
        $this->company();
        $customer = $this->customer();
        $y = (int) date('Y') - 2;

        $fy = $this->call('POST', '/api/accounting/fiscal-years/create', ['name' => (string) $y, 'startDate' => "{$y}-01-01", 'endDate' => "{$y}-12-31"], 201);
        $invoice = $this->invoice("{$y}-03-10", $customer);
        $this->pay($invoice, 50000, "{$y}-04-02");   // reste 68 000 dû

        // Un brouillon bloque la clôture.
        $draft = $this->call('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => "{$y}-12-20"], 201);
        $journals = array_column($this->call('GET', '/api/accounting/journals')['data'], 'id', 'code');
        $entry = $this->call('POST', '/api/accounting/entries/create', ['journalId' => $journals['OD'], 'entryDate' => "{$y}-12-20", 'label' => 'Brouillon'], 201);
        $this->call('POST', "/api/accounting/fiscal-years/{$fy['id']}/close", [], 422);
        $this->call('DELETE', "/api/accounting/entries/{$entry['id']}", [], 204);
        $this->call('DELETE', "/api/accounting/invoices/{$draft['id']}", [], 204);

        $closed = $this->call('POST', "/api/accounting/fiscal-years/{$fy['id']}/close");
        self::assertSame('closed', $closed['status']);
        self::assertNotNull($closed['closingEntry']);
        self::assertNotNull($closed['openingEntry']);
        $this->call('POST', "/api/accounting/fiscal-years/{$fy['id']}/close", [], 422);

        // Écriture de clôture : 706 soldé, bénéfice de 100 000 au 131.
        $closing = $this->call('GET', '/api/accounting/entries/'.$closed['closingEntry']['id']);
        self::assertSame('closing', $closing['kind']);
        $byAccount = [];
        foreach ($closing['lines'] as $line) {
            $byAccount[$line['account']['code']] = $line['debit'] - $line['credit'];
        }
        self::assertEqualsWithDelta(-100000, $byAccount['131'] ?? 0, 0.01, 'Bénéfice au crédit du 131');

        // À-nouveaux au 1er janvier suivant : clients 68 000, banque 50 000, TVA −18 000, résultat −100 000.
        $opening = $this->call('GET', '/api/accounting/entries/'.$closed['openingEntry']['id']);
        self::assertSame(($y + 1).'-01-01', substr($opening['entryDate'], 0, 10));
        $an = [];
        foreach ($opening['lines'] as $line) {
            $an[$line['account']['code']] = ($an[$line['account']['code']] ?? 0) + $line['debit'] - $line['credit'];
        }
        self::assertEqualsWithDelta(68000, $an['411'], 0.01);
        self::assertEqualsWithDelta(50000, $an['521'], 0.01);
        self::assertEqualsWithDelta(-18000, $an['4431'], 0.01);
        self::assertEqualsWithDelta(-100000, $an['131'], 0.01);
        self::assertArrayNotHasKey('706', $an, 'Pas de compte de résultat dans les à-nouveaux');

        // Les états restent justes : le compte de résultat ignore la clôture,
        // le bilan ignore les à-nouveaux (l'historique est en base).
        $income = $this->call('GET', "/api/accounting/reports/income-statement?from={$y}-01-01&to={$y}-12-31");
        self::assertEqualsWithDelta(100000, $this->figure($income, 'XI'), 0.01, 'Résultat net de l\'exercice clos');
        foreach ([$y.'-12-31', ($y + 1).'-12-31'] as $at) {
            $sheet = $this->call('GET', "/api/accounting/reports/balance-sheet?to={$at}");
            foreach ($sheet['checks'] as $check) {
                self::assertTrue($check['ok'], "Bilan au {$at} : {$check['label']}");
            }
            self::assertEqualsWithDelta(118000, $this->figure($sheet, 'BZ'), 0.01, "Total actif au {$at}");
        }

        // Balance d'ouverture de l'exercice suivant : les à-nouveaux.
        $trial = array_column($this->call('GET', '/api/accounting/balance?from='.($y + 1).'-01-01&to='.($y + 1).'-01-01')['data'], null, 'code');
        self::assertEqualsWithDelta(68000, (float) $trial['411']['debit'], 0.01);

        // L'exercice clos est figé ; le suivant existe et le règlement du solde y est accepté et lettré.
        $late = $this->call('POST', '/api/accounting/entries/create', ['journalId' => $journals['OD'], 'entryDate' => "{$y}-12-31", 'label' => 'Tardive'], 201);
        $this->call('POST', "/api/accounting/entries/{$late['id']}/lines", ['accountId' => $this->account('521'), 'debit' => 10], 201);
        $this->call('POST', "/api/accounting/entries/{$late['id']}/lines", ['accountId' => $this->account('571'), 'credit' => 10], 201);
        $this->call('POST', "/api/accounting/entries/{$late['id']}/post", [], 422);
        $this->call('PATCH', "/api/accounting/fiscal-years/{$fy['id']}", ['name' => 'Renommé'], 400);
        $this->call('DELETE', "/api/accounting/fiscal-years/{$fy['id']}", [], 422);

        $years = array_column($this->call('GET', '/api/accounting/fiscal-years')['data'], 'status', 'name');
        self::assertSame('open', $years[(string) ($y + 1)] ?? null, 'Exercice suivant ouvert');

        $this->pay($invoice, 68000, ($y + 1).'-02-15');
        self::assertSame([], $this->receivableLines('open'), 'La facture de l\'exercice clos est lettrée avec son règlement de l\'exercice suivant');
    }

    private function account(string $code): string
    {
        return array_column($this->call('GET', '/api/accounting/accounts?limit=200')['data'], 'id', 'code')[$code];
    }

    private function figure(array $report, string $ref): float
    {
        foreach ($report['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                if (($row['cells']['ref'] ?? null) === $ref) {
                    return (float) ($row['cells']['current'] ?? 0);
                }
            }
        }
        self::fail("Poste {$ref} absent");
    }
}
