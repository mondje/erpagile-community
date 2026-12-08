<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Tests\Functional\ApiTestCase;

/**
 * Parcours métier de bout en bout, par l'API comme le frontend les joue :
 * achats → stock, facture → règlement → payée, partie double, congés,
 * projets et tableaux de bord.
 *
 * Chaque test crée ses propres données (noms uniques) : la base de test n'est
 * pas vidée entre deux exécutions.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class WorkflowTest extends ApiTestCase
{
    private function uid(): string
    {
        return substr(bin2hex(random_bytes(4)), 0, 8);
    }

    /** POST puis renvoie le corps, en échouant avec le contexte sur un statut inattendu. */
    private function post(string $uri, array $payload = [], int $expected = 200, string $context = ''): array
    {
        $this->request('POST', $uri, $payload);
        $this->assertStatus($expected, $context ?: $uri);

        return $this->json() ?? [];
    }

    private function get(string $uri): array
    {
        $this->request('GET', $uri);
        $this->assertStatus(200, $uri);

        return $this->json() ?? [];
    }

    private function product(float $price = 450000, float $cost = 350000): string
    {
        $uid = $this->uid();

        return $this->post('/api/products/create', ['name' => 'Article '.$uid, 'sku' => 'SKU-'.$uid, 'price' => $price, 'cost' => $cost], 201)['id'];
    }

    private function customer(): string
    {
        $uid = $this->uid();

        return $this->post('/api/customers/create', ['name' => 'Client '.$uid, 'email' => $uid.'@client.ci', 'type' => 'company'], 201)['id'];
    }

    private function stockOf(string $productId): float
    {
        foreach ($this->get('/api/inventory/stock?limit=200')['data'] ?? [] as $row) {
            if (($row['productId'] ?? null) === $productId || (($row['product']['id'] ?? null) === $productId)) {
                return (float) $row['quantity'];
            }
        }

        return 0.0;
    }

    public function testUneCommandeReceptionneeEntreEnStockEtUneSortieExcedentaireEstRefusee(): void
    {
        $product = $this->product();
        $supplier = $this->post('/api/purchase/suppliers/create', ['name' => 'Fournisseur '.$this->uid()], 201)['id'];
        $order = $this->post('/api/purchase/orders/create', ['supplierId' => $supplier, 'orderDate' => date('Y-m-d')], 201);

        self::assertMatchesRegularExpression('/^BC-\d{4}-\d{4}$/', (string) $order['reference']);
        $this->post("/api/purchase/orders/{$order['id']}/confirm", [], 422, 'Une commande vide ne se confirme pas');

        $line = $this->post("/api/purchase/orders/{$order['id']}/lines", ['productId' => $product, 'description' => 'Réception test', 'quantity' => 10, 'unitPrice' => 350000, 'taxRate' => 18], 201);
        self::assertEqualsWithDelta(4130000, (float) $line['total'], 0.01, '10 × 350 000 + TVA 18 %');

        foreach (['send', 'confirm', 'receive'] as $transition) {
            $this->post("/api/purchase/orders/{$order['id']}/{$transition}");
        }
        self::assertSame('received', $this->get("/api/purchase/orders/{$order['id']}")['status']);
        self::assertEqualsWithDelta(10, $this->stockOf($product), 0.001, 'La réception fait entrer 10 unités');

        $warehouse = $this->get('/api/inventory/warehouses')['data'][0]['id'];
        $move = $this->post('/api/inventory/moves/create', ['type' => 'delivery', 'productId' => $product, 'warehouseId' => $warehouse, 'quantity' => 50, 'moveDate' => date('Y-m-d')], 201);
        $this->post("/api/inventory/moves/{$move['id']}/validate", [], 422, 'Livrer 50 sur un stock de 10 est refusé');
        self::assertEqualsWithDelta(10, $this->stockOf($product), 0.001);
    }

    public function testUneFactureComptabiliseeSeRegleEtPasseAPayee(): void
    {
        $invoice = $this->post('/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $this->customer(), 'invoiceDate' => date('Y-m-d')], 201);
        $this->post("/api/accounting/invoices/{$invoice['id']}/lines", ['productId' => $this->product(), 'description' => 'Licence', 'quantity' => 2, 'unitPrice' => 450000, 'taxRate' => 18], 201);

        $posted = $this->post("/api/accounting/invoices/{$invoice['id']}/post");
        self::assertMatchesRegularExpression('/^FAC-\d{4}-\d{4}$/', (string) $posted['number']);
        self::assertEqualsWithDelta(1062000, (float) $posted['amountDue'], 0.01);

        $this->request('PATCH', "/api/accounting/invoices/{$invoice['id']}", ['reference' => 'modif']);
        self::assertGreaterThanOrEqual(400, $this->status(), 'Une facture comptabilisée est figée');

        $bank = null;
        foreach ($this->get('/api/accounting/journals')['data'] as $journal) {
            if ('BNQ' === $journal['code']) {
                $bank = $journal['id'];
            }
        }
        self::assertNotNull($bank, 'Le journal de banque est provisionné à l\'installation');

        $payment = ['invoiceId' => $invoice['id'], 'journalId' => $bank, 'paymentDate' => date('Y-m-d'), 'method' => 'bank_transfer'];
        $this->post('/api/accounting/payments/create', $payment + ['amount' => 2000000], 400, 'Un trop-perçu est refusé');
        $this->post('/api/accounting/payments/create', $payment + ['amount' => 1062000], 201);

        $paid = $this->get("/api/accounting/invoices/{$invoice['id']}");
        self::assertSame('paid', $paid['status']);
        self::assertEqualsWithDelta(0, (float) $paid['amountDue'], 0.01);
    }

    public function testLaBalanceResteEquilibreeEtUneEcritureDesequilibreeEstRefusee(): void
    {
        $balance = $this->get('/api/accounting/balance');
        $rows = $balance['data'] ?? $balance;
        $debit = array_sum(array_map(static fn ($r) => (float) $r['debit'], $rows));
        $credit = array_sum(array_map(static fn ($r) => (float) $r['credit'], $rows));
        self::assertEqualsWithDelta($debit, $credit, 0.01, 'Total débit = total crédit');

        $journals = $this->get('/api/accounting/journals')['data'];
        $od = array_values(array_filter($journals, static fn ($j) => 'OD' === $j['code']))[0]['id'];
        $accounts = $this->get('/api/accounting/accounts?limit=200')['data'];
        $expense = array_values(array_filter($accounts, static fn ($a) => '601' === $a['code']))[0]['id'];

        $entry = $this->post('/api/accounting/entries/create', ['journalId' => $od, 'entryDate' => date('Y-m-d'), 'label' => 'Test '.$this->uid()], 201);
        $this->post("/api/accounting/entries/{$entry['id']}/lines", ['accountId' => $expense, 'debit' => 1000], 201);
        $this->post("/api/accounting/entries/{$entry['id']}/post", [], 422, 'Une écriture déséquilibrée ne se comptabilise pas');
    }

    public function testUnCongeSuitSonCycleEtUnRefusExigeUneSoumission(): void
    {
        $employee = $this->post('/api/hr/employees/create', ['firstName' => 'Test', 'lastName' => $this->uid(), 'contractType' => 'permanent', 'hireDate' => '2024-01-01'], 201);
        self::assertMatchesRegularExpression('/^EMP-\d{4}$/', (string) $employee['employeeNumber']);

        $types = $this->get('/api/hr/leave-types')['data'];
        $cp = array_values(array_filter($types, static fn ($t) => 'CP' === $t['code']))[0]['id'] ?? $types[0]['id'];

        $leave = $this->post('/api/hr/leaves/create', ['employeeId' => $employee['id'], 'leaveTypeId' => $cp, 'startDate' => '2026-11-02', 'endDate' => '2026-11-06'], 201);
        self::assertEqualsWithDelta(5, (float) $leave['days'], 0.01, 'Cinq jours ouvrés du lundi au vendredi');

        $this->post("/api/hr/leaves/{$leave['id']}/approve", [], 422, 'Un brouillon ne s\'approuve pas');
        $this->post("/api/hr/leaves/{$leave['id']}/submit");
        self::assertSame('approved', $this->post("/api/hr/leaves/{$leave['id']}/approve")['status']);
    }

    public function testLAvancementDUnProjetSuitSesTaches(): void
    {
        $project = $this->post('/api/project/projects/create', ['name' => 'Projet '.$this->uid(), 'budget' => 1000000], 201);
        $a = $this->post('/api/project/tasks/create', ['projectId' => $project['id'], 'title' => 'A'], 201);
        $this->post('/api/project/tasks/create', ['projectId' => $project['id'], 'title' => 'B'], 201);
        $this->post('/api/project/timesheets/create', ['taskId' => $a['id'], 'hours' => 2.5], 201);

        $this->request('PATCH', "/api/project/tasks/{$a['id']}", ['stage' => 'done']);
        $this->assertStatus(200);

        $reloaded = $this->get("/api/project/projects/{$project['id']}");
        self::assertSame(50, $reloaded['progress']);
        self::assertEqualsWithDelta(2.5, (float) $reloaded['spentHours'], 0.001);
    }

    public function testChaqueTableauDeBordRepondAvecSesIndicateurs(): void
    {
        $expected = [
            'hr' => ['headcount', 'byDepartment', 'recruitment'],
            'crm' => ['pipelineValue', 'pipelineByStage', 'wonByMonth'],
            'accounting' => ['revenueMonth', 'receivable', 'revenueByMonth'],
            'project' => ['activeProjects', 'tasksByStage'],
            'purchase' => ['toReceive', 'stockValue', 'spendByMonth'],
            'inventory' => ['stockValue', 'outOfStock', 'inByMonth', 'valueByWarehouse', 'movesByType'],
        ];

        foreach ($expected as $module => $keys) {
            $data = $this->get("/api/{$module}/dashboard");
            foreach ($keys as $key) {
                self::assertArrayHasKey($key, $data, sprintf('Tableau de bord %s : indicateur %s', $module, $key));
            }
            $this->get("/api/modules/{$module}/views/dashboard?resource=dashboard");
        }
    }
}
