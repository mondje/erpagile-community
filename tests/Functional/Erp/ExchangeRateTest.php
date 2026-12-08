<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Tests\Functional\ApiTestCase;

/**
 * Factures en devise étrangère : conversion au cours du jour de la facture
 * (saisi, ou parité fixe du pack pays), gain ou perte de change au règlement,
 * lettrage exact malgré les arrondis.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ExchangeRateTest extends ApiTestCase
{
    /** @var array<string, string> */
    private array $scope = [];

    private function call(string $method, string $uri, array $payload = [], int $expected = 200): array
    {
        $uri .= 'GET' === $method ? (str_contains($uri, '?') ? '&' : '?').'companyId='.$this->scope['companyId'] : '';
        $this->request($method, $uri, 'GET' === $method ? null : $this->scope + $payload);
        $this->assertStatus($expected, "{$method} {$uri}");

        return $this->json() ?? [];
    }

    private function setUpCompany(): string
    {
        $uid = bin2hex(random_bytes(3));
        $company = $this->call2('POST', '/api/companies/create', ['name' => 'Devises '.$uid, 'countryCode' => 'CI'], 201);
        $this->scope = ['companyId' => $company['id']];

        return $this->call('POST', '/api/customers/create', ['name' => 'Client '.$uid, 'email' => "fx-{$uid}@exemple.ci", 'type' => 'company'], 201)['id'];
    }

    private function call2(string $method, string $uri, array $payload, int $expected): array
    {
        $this->request($method, $uri, $payload);
        $this->assertStatus($expected, "{$method} {$uri}");

        return $this->json() ?? [];
    }

    private function invoice(string $customer, string $currency, float $price, float $tax, string $date): array
    {
        $invoice = $this->call('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'currency' => $currency, 'invoiceDate' => $date], 201);
        $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/lines", ['description' => 'Prestation', 'quantity' => 1, 'unitPrice' => $price, 'taxRate' => $tax], 201);

        return $invoice;
    }

    private function pay(array $invoice, float $amount, string $date, int $expected = 201): array
    {
        $bank = array_column($this->call('GET', '/api/accounting/journals')['data'], 'id', 'code')['BNQ'];

        return $this->call('POST', '/api/accounting/payments/create', ['invoiceId' => $invoice['id'], 'journalId' => $bank, 'paymentDate' => $date, 'method' => 'bank_transfer', 'amount' => $amount], $expected);
    }

    /** @return array<string, float> solde (débit − crédit) par compte, écritures de la pièce */
    private function balances(string $from): array
    {
        $out = [];
        foreach ($this->call('GET', "/api/accounting/balance?from={$from}&limit=500")['data'] as $row) {
            $out[$row['code']] = (float) $row['debit'] - (float) $row['credit'];
        }

        return $out;
    }

    public function testUneFactureEnEurosSuitLaPariteFixeEtLeReglementDegageUnGainDeChange(): void
    {
        $customer = $this->setUpCompany();
        $invoice = $this->invoice($customer, 'EUR', 1000, 18, '2026-03-02');

        $posted = $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/post");
        self::assertEqualsWithDelta(655.957, $posted['exchangeRate'], 1e-6, 'Parité fixe du franc CFA');
        self::assertEqualsWithDelta(1180, $posted['total'], 0.001, 'La facture reste en euros');

        $sheet = $this->balances('2026-03-01');
        self::assertEqualsWithDelta(774029, $sheet['411'], 0.5, '1 180 € × 655,957, arrondi au franc');
        self::assertEqualsWithDelta(-655957, $sheet['706'] ?? $sheet['701'], 0.5);

        // Règlement au cours saisi de 660 : 778 800 F reçus pour 774 029 F de créance.
        $this->call('POST', '/api/accounting/exchange-rates/create', ['currency' => 'EUR', 'rateDate' => '2026-04-10', 'rate' => 660, 'source' => 'Banque'], 201);
        $this->pay($posted, 1180, '2026-04-15');

        $after = $this->balances('2026-03-01');
        self::assertEqualsWithDelta(0, $after['411'], 0.5, 'Créance soldée');
        self::assertEqualsWithDelta(778800, $after['521'], 0.5);
        self::assertEqualsWithDelta(-4771, $after['776'] ?? 0, 0.5, 'Gain de change');

        $paid = $this->call('GET', "/api/accounting/invoices/{$invoice['id']}");
        self::assertSame('paid', $paid['status']);
        $accounts = array_column($this->call('GET', '/api/accounting/reconciliation/accounts')['data'], null, 'code');
        self::assertSame(0, $accounts['411']['openLines'], 'Facture et règlement lettrés');
    }

    public function testSansCoursLaFactureEstRefuseePuisLesReglementsPartielsSoldentExactement(): void
    {
        $customer = $this->setUpCompany();
        $invoice = $this->invoice($customer, 'USD', 100, 0, '2026-05-04');
        $refused = $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/post", [], 422);
        self::assertSame(static::getContainer()->get('translator')->trans('accounting.fx.rate_missing', [], 'validators'), $refused['title']);

        $this->call('POST', '/api/accounting/exchange-rates/create', ['currency' => 'XOF', 'rateDate' => '2026-05-01', 'rate' => 1], 400);
        foreach ([['2026-05-01', 600], ['2026-05-20', 610], ['2026-06-10', 590]] as [$date, $rate]) {
            $this->call('POST', '/api/accounting/exchange-rates/create', ['currency' => 'USD', 'rateDate' => $date, 'rate' => $rate], 201);
        }
        $applicable = $this->call('GET', '/api/accounting/exchange-rates/applicable?currency=USD&date=2026-06-01');
        self::assertEqualsWithDelta(610, $applicable['rate'], 1e-6, 'Dernier cours à la date ou avant');

        $posted = $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/post");
        self::assertEqualsWithDelta(600, $posted['exchangeRate'], 1e-6);

        $this->pay($posted, 40, '2026-05-25');   // 24 400 reçus / 24 000 soldés : gain 400
        $this->pay($posted, 60, '2026-06-15');   // 35 400 reçus / 36 000 soldés : perte 600

        $sheet = $this->balances('2026-05-01');
        self::assertEqualsWithDelta(0, $sheet['411'], 0.5);
        self::assertEqualsWithDelta(-400, $sheet['776'] ?? 0, 0.5);
        self::assertEqualsWithDelta(600, $sheet['676'] ?? 0, 0.5);
        $accounts = array_column($this->call('GET', '/api/accounting/reconciliation/accounts')['data'], null, 'code');
        self::assertSame(0, $accounts['411']['openLines']);
    }

    public function testLesTableauxDeBordTotalisentDansLaDeviseDeLaSociete(): void
    {
        $customer = $this->setUpCompany();
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');

        $local = $this->invoice($customer, 'XOF', 100000, 0, $today);
        $this->call('POST', "/api/accounting/invoices/{$local['id']}/post");
        $foreign = $this->invoice($customer, 'EUR', 1000, 0, $today);
        $posted = $this->call('POST', "/api/accounting/invoices/{$foreign['id']}/post");   // parité fixe 655,957

        // Acompte de 500 € au cours du jour saisi (660) : 330 000 F encaissés,
        // 327 979 F de créance soldés (500 € au cours de la facture).
        $this->call('POST', '/api/accounting/exchange-rates/create', ['currency' => 'EUR', 'rateDate' => $today, 'rate' => 660], 201);
        $this->pay($posted, 500, $today);

        $board = $this->call('GET', '/api/accounting/dashboard');
        self::assertSame('XOF', $board['currency']['code']);
        self::assertEqualsWithDelta(755957, $board['revenueMonth'], 0.5, '100 000 F + 1 000 € convertis, pas 101 000');
        self::assertEqualsWithDelta(330000, $board['collectedMonth'], 0.5, 'Trésorerie réellement reçue');
        self::assertEqualsWithDelta(100000 + 655957 - 327979, $board['receivable'], 0.5);

        $stats = $this->call('GET', '/api/accounting/invoices/stats');
        self::assertEqualsWithDelta(755957, $stats['invoiced'], 0.5);
        self::assertEqualsWithDelta($board['receivable'], $stats['receivable'], 0.5);

        // Hors factures : dernier cours connu ; une devise sans cours n'est pas
        // additionnée et elle est signalée.
        $this->call('POST', '/api/project/projects/create', ['name' => 'Projet EUR', 'budget' => 1000, 'currency' => 'EUR'], 201);
        $this->call('POST', '/api/project/projects/create', ['name' => 'Projet XOF', 'budget' => 50000], 201);
        $this->call('POST', '/api/project/projects/create', ['name' => 'Projet JPY', 'budget' => 999999, 'currency' => 'JPY'], 201);

        $projects = $this->call('GET', '/api/project/dashboard');
        self::assertEqualsWithDelta(660000 + 50000, $projects['budget'], 0.5);
        self::assertSame(['JPY'], $projects['currency']['missingRates']);
    }
}
