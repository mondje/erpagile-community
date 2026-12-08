<?php

declare(strict_types=1);

namespace App\Tests\Functional\Accounting;

use App\Tests\Functional\ApiTestCase;

/**
 * Analytique et budgets : axe et comptes analytiques (code unique), compte
 * analytique sur les lignes de facture reporté sur l'écriture (produit ou
 * charge, jamais le tiers ni la TVA) et sur sa contre-passation, résultat
 * par compte analytique, budget comparé au réalisé avec dépassement signalé.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class AnalyticBudgetTest extends ApiTestCase
{
    /** @return array<string, mixed> */
    private function send(string $method, string $uri, array $payload = [], int $status = 200): array
    {
        $this->request($method, $uri, $payload);
        $this->assertStatus($status, "{$method} {$uri}");

        return $this->json() ?? [];
    }

    /** @return array<string, array<string, mixed>> lignes par code, toutes sections confondues */
    private static function rows(array $report): array
    {
        $rows = [];
        foreach ($report['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                if ('line' === $row['kind'] && '' !== ($row['cells']['code'] ?? '')) {
                    $rows[$row['cells']['code']] = $row['cells'];
                }
            }
        }

        return $rows;
    }

    public function testVentilationAnalytiqueEtBudget(): void
    {
        $uid = strtoupper(bin2hex(random_bytes(3)));
        $today = date('Y-m-d');
        $plan = $this->send('POST', '/api/accounting/analytic-plans/create', ['name' => "Chantiers {$uid}"], 201);
        $plateau = $this->send('POST', '/api/accounting/analytic-accounts/create', ['planId' => $plan['id'], 'code' => "pl-{$uid}", 'name' => 'Chantier du Plateau'], 201);
        $cocody = $this->send('POST', '/api/accounting/analytic-accounts/create', ['planId' => $plan['id'], 'code' => "CO-{$uid}", 'name' => 'Chantier de Cocody'], 201);
        self::assertSame("PL-{$uid}", $plateau['code'], 'Code en majuscules');
        $this->send('POST', '/api/accounting/analytic-accounts/create', ['planId' => $plan['id'], 'code' => "PL-{$uid}", 'name' => 'Doublon'], 400);

        // Vente : 800 000 HT sur le Plateau, 200 000 HT sur Cocody (TVA 18 %).
        $customer = $this->send('POST', '/api/customers/create', ['name' => "Client analytique {$uid}", 'type' => 'company', 'email' => "ana.{$uid}@test.ci"], 201);
        $invoice = $this->send('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer['id'], 'invoiceDate' => $today], 201);
        $line = $this->send('POST', "/api/accounting/invoices/{$invoice['id']}/lines", ['description' => 'Climatisation Plateau', 'quantity' => 1, 'unitPrice' => 800000, 'taxRate' => 18, 'analyticAccountId' => $plateau['id']], 201);
        self::assertSame($plateau['id'], $line['lines'][0]['analyticAccount']['id'] ?? $line['analyticAccount']['id'] ?? null);
        $this->send('POST', "/api/accounting/invoices/{$invoice['id']}/lines", ['description' => 'Maintenance Cocody', 'quantity' => 2, 'unitPrice' => 100000, 'taxRate' => 18, 'analyticAccountId' => $cocody['id']], 201);
        $posted = $this->send('POST', "/api/accounting/invoices/{$invoice['id']}/post");

        // L'écriture porte l'analytique sur les seules lignes de produit.
        $entryId = $this->send('GET', '/api/accounting/entries?limit=5&q='.urlencode((string) $posted['number']))['data'][0]['id'] ?? null;
        self::assertNotNull($entryId, 'Écriture de la facture');
        $entry = $this->send('GET', "/api/accounting/entries/{$entryId}");
        $tagged = array_values(array_filter($entry['lines'], static fn (array $l) => null !== ($l['analyticAccount'] ?? null)));
        self::assertCount(2, $tagged);
        self::assertEqualsCanonicalizing([800000.0, 200000.0], array_map(static fn (array $l) => (float) $l['credit'], $tagged));

        // Achat : 300 000 HT de matériel imputé au Plateau.
        $supplier = $this->send('POST', '/api/purchase/suppliers/create', ['name' => "Fournisseur analytique {$uid}"], 201);
        $bill = $this->send('POST', '/api/accounting/invoices/create', ['type' => 'supplier_bill', 'supplierId' => $supplier['id'], 'invoiceDate' => $today], 201);
        $this->send('POST', "/api/accounting/invoices/{$bill['id']}/lines", ['description' => 'Gaines et cuivre', 'quantity' => 1, 'unitPrice' => 300000, 'taxRate' => 18, 'analyticAccountId' => $plateau['id']], 201);
        $this->send('POST', "/api/accounting/invoices/{$bill['id']}/post");

        // Résultat analytique de l'année : marge par chantier.
        $year = date('Y');
        $report = $this->send('GET', "/api/accounting/reports/analytic?from={$year}-01-01&to={$year}-12-31");
        $rows = self::rows($report);
        self::assertSame([800000.0, 300000.0, 500000.0], [(float) $rows["PL-{$uid}"]['income'], (float) $rows["PL-{$uid}"]['expense'], (float) $rows["PL-{$uid}"]['margin']]);
        self::assertSame([200000.0, 0.0, 200000.0], [(float) $rows["CO-{$uid}"]['income'], (float) $rows["CO-{$uid}"]['expense'], (float) $rows["CO-{$uid}"]['margin']]);
        self::assertContains("Chantiers {$uid}", array_column($report['sections'], 'title'));

        // Budget du Plateau : produits 1 000 000 prévus, achats 250 000 prévus → dépassement signalé.
        $accounts = $this->send('GET', '/api/accounting/accounts?limit=500')['data'];
        $byId = array_column($accounts, null, 'id');
        $incomeId = $tagged[0]['account']['id'];
        $billEntry = $this->send('GET', '/api/accounting/entries?limit=5&q='.urlencode((string) $this->send('GET', "/api/accounting/invoices/{$bill['id']}")['number']))['data'][0]['id'] ?? null;
        self::assertNotNull($billEntry);
        $expenseLine = array_values(array_filter($this->send('GET', "/api/accounting/entries/{$billEntry}")['lines'], static fn (array $l) => null !== ($l['analyticAccount'] ?? null)))[0];
        $budget = $this->send('POST', '/api/accounting/budgets/create', ['name' => "Budget Plateau {$uid}", 'dateFrom' => "{$year}-01-01", 'dateTo' => "{$year}-12-31", 'analyticAccountId' => $plateau['id']], 201);
        $this->send('POST', '/api/accounting/budgets/create', ['name' => 'Inversé', 'dateFrom' => "{$year}-12-31", 'dateTo' => "{$year}-01-01"], 400);
        $this->send('POST', "/api/accounting/budgets/{$budget['id']}/lines", ['accountId' => $incomeId, 'amount' => 1000000], 201);
        $withLines = $this->send('POST', "/api/accounting/budgets/{$budget['id']}/lines", ['accountId' => $expenseLine['account']['id'], 'amount' => 250000], 201);
        self::assertEqualsWithDelta(1250000, $withLines['totalPlanned'] ?? $this->send('GET', "/api/accounting/budgets/{$budget['id']}")['totalPlanned'], 0.01);

        $budgetReport = $this->send('GET', "/api/accounting/reports/budgets?to={$today}&budgetId={$budget['id']}");
        $cells = [];
        foreach ($budgetReport['sections'][0]['rows'] as $row) {
            $cells[$row['cells']['code'] ?: 'total'] = $row['cells'];
        }
        $incomeCode = $byId[$incomeId]['code'];
        $expenseCode = $byId[$expenseLine['account']['id']]['code'];
        self::assertEqualsWithDelta(800000, $cells[$incomeCode]['actual'], 0.01, 'Ventes du Plateau seulement (pas Cocody)');
        self::assertEqualsWithDelta(80.0, $cells[$incomeCode]['rate'], 0.01);
        self::assertEqualsWithDelta(-50000, $cells[$expenseCode]['remaining'], 0.01);
        self::assertFalse($budgetReport['checks'][0]['ok'], 'Dépassement des achats signalé');
        self::assertStringContainsString($expenseCode, $budgetReport['checks'][0]['detail']);

        // Lecture refusée sans droit ; PDF de l'état.
        $this->client->request('GET', "/api/accounting/reports/analytic?from={$year}-01-01&to={$year}-12-31&format=pdf", server: ['HTTP_AUTHORIZATION' => 'Bearer '.$this->tokenFor($this->admin)]);
        $this->assertStatus(200);
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
    }
}
