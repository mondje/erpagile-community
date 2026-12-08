<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Tests\Functional\ApiTestCase;

/**
 * Pays hors OHADA : une société française tient sa comptabilité au plan
 * comptable général (banque 512, TVA collectée 44571, ventes 707), en euros
 * à deux décimales, et ses états suivent la présentation du PCG — sans une
 * ligne de code propre à la France.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class FranceTest extends ApiTestCase
{
    private function call(string $method, string $uri, array $payload = [], int $expected = 200): array
    {
        $this->request($method, $uri, $payload);
        $this->assertStatus($expected, "{$method} {$uri}");

        return $this->json() ?? [];
    }

    /** @return array<string, float> valeur de l'exercice par poste */
    private function report(string $name, string $query): array
    {
        $report = $this->call('GET', "/api/accounting/reports/{$name}{$query}");
        foreach ($report['checks'] as $check) {
            self::assertTrue($check['ok'], sprintf('%s : « %s » en échec (%s)', $name, $check['label'], $check['detail'] ?? ''));
        }
        $values = ['_summary' => $report['summary'], '_currency' => $report['currency']];
        foreach ($report['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                if (isset($row['cells']['ref'])) {
                    $values[$row['cells']['ref']] = (float) ($row['cells']['current'] ?? 0);
                }
            }
        }

        return $values;
    }

    public function testUneSocieteFrancaiseTientSaComptabiliteAuPcg(): void
    {
        $uid = bin2hex(random_bytes(3));
        $company = $this->call('POST', '/api/companies/create', ['name' => 'Lyon Conseil '.$uid, 'countryCode' => 'FR'], 201);
        self::assertSame('EUR', $company['currency']);
        $scope = ['companyId' => $company['id']];
        $query = '?companyId='.$company['id'];

        // Plan, journaux et taxes du PCG.
        $codes = array_column($this->call('GET', '/api/accounting/accounts'.$query.'&limit=200')['data'], 'code');
        foreach (['512', '530', '44571', '44566', '707', '641'] as $code) {
            self::assertContains($code, $codes, "Compte PCG {$code}");
        }
        self::assertNotContains('521', $codes, 'Pas de compte SYSCOHADA');
        $journals = array_column($this->call('GET', '/api/accounting/journals'.$query)['data'], 'id', 'code');
        self::assertArrayHasKey('VT', $journals);
        $rates = array_column($this->call('GET', '/api/accounting/taxes'.$query)['data'], 'rate');
        self::assertContains(5.5, array_map('floatval', $rates));

        // Vente de 1 000,00 € HT à 20 %, réglée à moitié.
        $customer = $this->call('POST', '/api/customers/create', $scope + ['name' => 'Client '.$uid, 'email' => $uid.'@exemple.fr', 'type' => 'company'], 201)['id'];
        $invoice = $this->call('POST', '/api/accounting/invoices/create', $scope + ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => date('Y-m-d')], 201);
        self::assertSame('EUR', $invoice['currency'], 'Devise de la société par défaut');
        $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/lines", $scope + ['description' => 'Conseil', 'quantity' => 2, 'unitPrice' => 500, 'taxRate' => 20], 201);
        $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/post", $scope);
        $this->call('POST', '/api/accounting/payments/create', $scope + ['invoiceId' => $invoice['id'], 'journalId' => $journals['BQ'], 'paymentDate' => date('Y-m-d'), 'method' => 'bank_transfer', 'amount' => 600], 201);

        $year = date('Y');
        $income = $this->report('income-statement', $query."&from={$year}-01-01&to={$year}-12-31");
        self::assertSame('EUR', $income['_currency']);
        self::assertEqualsWithDelta(1000.0, $income['P1'], 0.001, 'Ventes de marchandises (707, compte par défaut du journal VT)');
        self::assertEqualsWithDelta(1000.0, $income['CA'], 0.001, 'Chiffre d\'affaires net');
        self::assertEqualsWithDelta(1000.0, $income['R5'], 0.001, 'Bénéfice');

        $sheet = $this->report('balance-sheet', $query."&to={$year}-12-31");
        self::assertEqualsWithDelta($sheet['ATT'], $sheet['LTT'], 0.001, 'Actif = passif');
        self::assertEqualsWithDelta(600.0, $sheet['A6'], 0.001, 'Clients : 1 200 − 600');
        self::assertEqualsWithDelta(600.0, $sheet['A9'], 0.001, 'Disponibilités (512)');
        self::assertEqualsWithDelta(200.0, $sheet['L14'], 0.001, 'TVA collectée en dettes fiscales');
        self::assertEqualsWithDelta(1000.0, $sheet['L6'], 0.001, 'Résultat de l\'exercice');

        $vat = $this->report('vat', $query."&from={$year}-01-01&to={$year}-12-31");
        self::assertEqualsWithDelta(200.0, $vat['_summary'][0]['value'], 0.001, 'TVA collectée, rapprochée du compte 44571');

        // Facture PDF : identifiant fiscal au libellé français.
        $this->call('PUT', '/api/companies/'.$company['id'], ['taxId' => 'FR12 123456789']);
        $this->request('GET', "/api/accounting/invoices/{$invoice['id']}/pdf".$query);
        $this->assertStatus(200, 'PDF');
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());
    }

    public function testSansPackDePaieLeRegimeEstVideMaisPret(): void
    {
        $this->requireModules('payroll');

        $company = $this->call('POST', '/api/companies/create', ['name' => 'Paris Atelier '.bin2hex(random_bytes(3)), 'countryCode' => 'FR'], 201);
        $policies = $this->call('GET', '/api/payroll/settings?companyId='.$company['id'])['data'] ?? [];
        self::assertCount(1, $policies);
        self::assertSame('FR', $policies[0]['country']);
        self::assertSame('EUR', $policies[0]['currency']);
        self::assertSame(2, $policies[0]['decimals']);
    }
}
