<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Tests\Functional\ApiTestCase;

/**
 * Commande client de bout en bout : confirmation, expédition qui sort le
 * stock (refusée si un article manque), livraison, facture créée depuis la
 * commande puis comptabilisée. Les étapes hors ordre sont refusées.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SalesFlowTest extends ApiTestCase
{
    private function call(string $method, string $uri, array $payload = [], int $expected = 200, string $context = ''): array
    {
        $this->request($method, $uri, 'GET' === $method ? null : $payload);
        $this->assertStatus($expected, $context ?: "{$method} {$uri}");

        return $this->json() ?? [];
    }

    private function stockOf(string $productId): float
    {
        foreach ($this->call('GET', '/api/inventory/stock?limit=500')['data'] ?? [] as $row) {
            if (($row['productId'] ?? $row['product']['id'] ?? null) === $productId) {
                return (float) $row['quantity'];
            }
        }

        return 0.0;
    }

    public function testUneCommandeSExpedieSurStockPuisSeFacture(): void
    {
        $uid = bin2hex(random_bytes(4));
        $customer = $this->call('POST', '/api/customers/create', ['name' => 'Client '.$uid, 'type' => 'company', 'email' => "vente-{$uid}@tests.local"], 201)['id'];
        $contact = $this->call('POST', '/api/contacts/create', ['customerId' => $customer, 'firstName' => 'Awa', 'lastName' => 'Koné '.$uid, 'email' => "awa-{$uid}@tests.local"], 201)['id'];
        $product = $this->call('POST', '/api/products/create', ['name' => 'Imprimante '.$uid, 'sku' => 'IMP-'.$uid, 'price' => 150000, 'cost' => 100000], 201)['id'];
        // L'entrepôt d'où partent les expéditions : celui par défaut, sinon le premier actif.
        $warehouses = $this->call('GET', '/api/inventory/warehouses?limit=100')['data'];
        $default = array_values(array_filter($warehouses, static fn (array $w): bool => (bool) ($w['isDefault'] ?? false)));
        $active = array_values(array_filter($warehouses, static fn (array $w): bool => (bool) ($w['active'] ?? true)));
        usort($active, static fn (array $a, array $b): int => strcmp((string) $a['createdAt'], (string) $b['createdAt']));
        $warehouse = ($default[0] ?? $active[0])['id'];

        // 3 en stock.
        $receipt = $this->call('POST', '/api/inventory/moves/create', ['type' => 'receipt', 'productId' => $product, 'warehouseId' => $warehouse, 'quantity' => 3, 'unitCost' => 100000, 'moveDate' => date('Y-m-d')], 201);
        $this->call('POST', "/api/inventory/moves/{$receipt['id']}/validate");
        $before = $this->stockOf($product);

        $order = $this->call('POST', '/api/sales-orders/create', ['subject' => 'Équipement', 'contactId' => $contact, 'customerId' => $customer, 'orderDate' => date('Y-m-d'), 'taxRate' => 18], 201);
        $id = $order['id'];
        $this->call('POST', "/api/sales-orders/{$id}/confirm", [], 422, 'Commande vide');
        $this->call('POST', "/api/sales-orders/{$id}/items", ['description' => 'Imprimante', 'productId' => $product, 'quantity' => 5, 'unitPrice' => 150000, 'discount' => 10], 201);
        $this->call('POST', "/api/sales-orders/{$id}/items", ['description' => 'Installation', 'quantity' => 1, 'unitPrice' => 25000], 201);

        $this->call('POST', "/api/inventory/sales-orders/{$id}/ship", [], 422, 'Brouillon : pas d\'expédition');
        $this->call('POST', "/api/sales-orders/{$id}/deliver", [], 422, 'Pas de livraison avant expédition');
        $this->call('POST', "/api/sales-orders/{$id}/confirm");
        $this->call('POST', "/api/sales-orders/{$id}/items", ['description' => 'Ajout tardif', 'quantity' => 1, 'unitPrice' => 1], 422, 'Commande confirmée figée');

        $refused = $this->call('POST', "/api/inventory/sales-orders/{$id}/ship", [], 422, '5 demandées, 3 en stock');
        self::assertStringContainsString('Imprimante '.$uid, $refused['title']);
        self::assertEqualsWithDelta($before, $this->stockOf($product), 0.001, 'Rien n\'est sorti');

        $more = $this->call('POST', '/api/inventory/moves/create', ['type' => 'receipt', 'productId' => $product, 'warehouseId' => $warehouse, 'quantity' => 2, 'unitCost' => 100000, 'moveDate' => date('Y-m-d')], 201);
        $this->call('POST', "/api/inventory/moves/{$more['id']}/validate");

        $shipped = $this->call('POST', "/api/inventory/sales-orders/{$id}/ship");
        self::assertSame('shipped', $shipped['status']);
        self::assertCount(1, $shipped['moves'], 'Une sortie pour l\'article ; la prestation ne sort pas de stock');
        self::assertEqualsWithDelta($before + 2 - 5, $this->stockOf($product), 0.001);
        $this->call('POST', "/api/inventory/sales-orders/{$id}/ship", [], 422, 'Pas deux expéditions');
        $this->call('POST', "/api/sales-orders/{$id}/cancel", [], 422, 'Une commande expédiée ne s\'annule plus');
        $this->call('POST', "/api/sales-orders/{$id}/deliver");

        // Facture : 5 × 150 000 − 10 % + 25 000 = 700 000 HT, TVA 18 % = 126 000.
        $invoice = $this->call('POST', "/api/accounting/invoices/from-sales-order/{$id}", [], 201);
        self::assertSame('draft', $invoice['status']);
        self::assertSame($order['orderNumber'], $invoice['reference']);
        self::assertCount(2, $invoice['lines']);
        self::assertEqualsWithDelta(700000, $invoice['subtotal'], 0.01);
        self::assertEqualsWithDelta(126000, $invoice['taxAmount'], 0.01);
        self::assertEqualsWithDelta(826000, $invoice['total'], 0.01);
        $this->call('POST', "/api/accounting/invoices/from-sales-order/{$id}", [], 422, 'Une seule facture par commande');

        $posted = $this->call('POST', "/api/accounting/invoices/{$invoice['id']}/post");
        self::assertSame('posted', $posted['status']);
    }

    public function testUneFactureAnnuleePermetDeRefacturer(): void
    {
        $uid = bin2hex(random_bytes(4));
        $customer = $this->call('POST', '/api/customers/create', ['name' => 'Client '.$uid, 'type' => 'company', 'email' => "refact-{$uid}@tests.local"], 201)['id'];
        $contact = $this->call('POST', '/api/contacts/create', ['customerId' => $customer, 'firstName' => 'Yao', 'lastName' => 'N. '.$uid, 'email' => "yao-{$uid}@tests.local"], 201)['id'];
        $order = $this->call('POST', '/api/sales-orders/create', ['subject' => 'Conseil', 'contactId' => $contact, 'customerId' => $customer], 201);
        $this->call('POST', "/api/sales-orders/{$order['id']}/items", ['description' => 'Audit', 'quantity' => 1, 'unitPrice' => 300000], 201);
        $this->call('POST', "/api/accounting/invoices/from-sales-order/{$order['id']}", [], 422, 'Brouillon non facturable');
        $this->call('POST', "/api/sales-orders/{$order['id']}/confirm");

        $first = $this->call('POST', "/api/accounting/invoices/from-sales-order/{$order['id']}", [], 201);
        $this->call('POST', "/api/accounting/invoices/{$first['id']}/cancel");
        $second = $this->call('POST', "/api/accounting/invoices/from-sales-order/{$order['id']}", [], 201);
        self::assertNotSame($first['id'], $second['id']);
    }
}
