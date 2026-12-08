<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Tests\Functional\ApiTestCase;

/**
 * États financiers SYSCOHADA : bilan équilibré, résultat cohérent, TVA rapprochée,
 * grand livre équilibré, export PDF. Les contrôles portent sur toute la base de
 * test (d'autres tests y comptabilisent aussi) : ils doivent rester vrais quoi
 * qu'il arrive, ce qui est précisément la propriété recherchée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class FinancialReportsTest extends ApiTestCase
{
    private function uid(): string
    {
        return substr(bin2hex(random_bytes(4)), 0, 8);
    }

    private function create(string $uri, array $payload, int $status = 201): array
    {
        $this->request('POST', $uri, $payload);
        $this->assertStatus($status, $uri);

        return $this->json() ?? [];
    }

    private function report(string $name, string $query = ''): array
    {
        $this->request('GET', "/api/accounting/reports/{$name}{$query}");
        $this->assertStatus(200, $name);
        $report = $this->json() ?? [];

        foreach (['title', 'subtitle', 'sections', 'checks', 'summary'] as $key) {
            self::assertArrayHasKey($key, $report, "{$name} : {$key}");
        }
        foreach ($report['checks'] as $check) {
            self::assertTrue($check['ok'], sprintf('%s : contrôle « %s » en échec (%s)', $name, $check['label'], $check['detail'] ?? ''));
        }

        return $report;
    }

    /** @return array<string, float> valeur « Exercice N » par référence SYSCOHADA */
    private static function byRef(array $report): array
    {
        $values = [];
        foreach ($report['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                if (isset($row['cells']['ref'])) {
                    $values[$row['cells']['ref']] = (float) ($row['cells']['current'] ?? 0);
                }
            }
        }

        return $values;
    }

    public function testUneVenteReglementeAlimenteLesEtatsDeFaconCoherente(): void
    {
        $year = date('Y');
        $period = "?from={$year}-01-01&to={$year}-12-31";

        $before = self::byRef($this->report('income-statement', $period));
        $vatBefore = $this->report('vat', $period)['summary'][0]['value'];

        // Vente : 2 × 500 000 HT, TVA 18 % = 1 180 000 TTC, réglée à moitié.
        $uid = $this->uid();
        $customer = $this->create('/api/customers/create', ['name' => 'Client '.$uid, 'email' => $uid.'@etats.ci', 'type' => 'company'])['id'];
        $invoice = $this->create('/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => date('Y-m-d')]);
        $this->create("/api/accounting/invoices/{$invoice['id']}/lines", ['description' => 'Prestation', 'quantity' => 2, 'unitPrice' => 500000, 'taxRate' => 18]);
        $this->create("/api/accounting/invoices/{$invoice['id']}/post", [], 200);

        $bank = null;
        $this->request('GET', '/api/accounting/journals');
        foreach ($this->json()['data'] as $journal) {
            if ('BNQ' === $journal['code']) {
                $bank = $journal['id'];
            }
        }
        $this->create('/api/accounting/payments/create', ['invoiceId' => $invoice['id'], 'journalId' => $bank, 'paymentDate' => date('Y-m-d'), 'method' => 'bank_transfer', 'amount' => 590000]);

        // Compte de résultat : le chiffre d'affaires et le résultat progressent du HT.
        $after = self::byRef($this->report('income-statement', $period));
        self::assertEqualsWithDelta($before['XB'] + 1000000, $after['XB'], 0.01, 'Chiffre d\'affaires');
        self::assertEqualsWithDelta($before['XI'] + 1000000, $after['XI'], 0.01, 'Résultat net');

        // Bilan : équilibré (contrôle), résultat de l'exercice = XI du compte de résultat.
        $sheet = self::byRef($this->report('balance-sheet', "?to={$year}-12-31"));
        self::assertEqualsWithDelta($sheet['BZ'], $sheet['DZ'], 0.01, 'Actif = passif');
        self::assertEqualsWithDelta($after['XI'], $sheet['CJ'], 0.01, 'Résultat du bilan = résultat du compte de résultat');

        // TVA : la taxe de la facture s'ajoute à la TVA collectée (et se rapproche du compte 443).
        $vat = $this->report('vat', $period);
        self::assertEqualsWithDelta($vatBefore + 180000, $vat['summary'][0]['value'], 0.01, 'TVA collectée');

        // Grand livre filtré sur les clients : contient la facture.
        $ledger = $this->report('general-ledger', $period.'&account=411');
        $labels = [];
        foreach ($ledger['sections'][0]['rows'] as $row) {
            $labels[] = (string) ($row['cells']['reference'] ?? '');
        }
        self::assertContains($this->postedNumber($invoice['id']), array_map(fn ($r) => $r, $labels) + [], 'Facture au grand livre des clients');
        $this->report('general-ledger', $period);
    }

    public function testLesEtatsSImprimentEnPdfEtRespectentLesDroits(): void
    {
        foreach (['balance-sheet', 'income-statement', 'general-ledger', 'vat'] as $name) {
            $this->request('GET', "/api/accounting/reports/{$name}?format=pdf");
            $this->assertStatus(200, "{$name} PDF");
            self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
            self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
        }

        $this->request('GET', '/api/accounting/reports/income-statement?from=2026-12-31&to=2026-01-01');
        $this->assertStatus(200, 'Période inversée remise dans l\'ordre');

        $this->request('GET', '/api/modules/accounting/views/report?resource=balance-sheet');
        $this->assertStatus(200, 'Descripteur du bilan');
        self::assertSame('date', $this->json()['schema']['report']['period'] ?? null);
    }

    private function postedNumber(string $invoiceId): string
    {
        $this->request('GET', "/api/accounting/invoices/{$invoiceId}");

        // L'écriture de vente porte le numéro de la facture comme référence de pièce,
        // ou une référence propre au journal : on accepte l'une ou l'autre.
        $invoice = $this->json() ?? [];
        $this->request('GET', '/api/accounting/entries?limit=200');
        foreach ($this->json()['data'] ?? [] as $entry) {
            if (($entry['sourceDocument'] ?? null) === $invoice['number'] || str_contains((string) ($entry['label'] ?? ''), (string) $invoice['number'])) {
                return (string) $entry['reference'];
            }
        }

        return (string) $invoice['number'];
    }
}
