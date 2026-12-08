<?php

declare(strict_types=1);

namespace App\Tests\Functional\Inventory;

use App\Tests\Functional\ApiTestCase;

/**
 * Inventaire physique : entrepôt dédié, articles en stock ajoutés d'un coup,
 * quantités comptées, écarts relus à la validation (une vente faite pendant
 * le comptage compte), ajustements validés, article non compté laissé tel
 * quel, inventaire figé, doublon refusé.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class StockCountTest extends ApiTestCase
{
    /** @param array<string, mixed> $payload */
    private function call(string $method, string $uri, array $payload = [], int $expected = 200): array
    {
        $this->request($method, $uri, 'GET' === $method ? null : $payload);
        $this->assertStatus($expected, "{$method} {$uri}");

        return $this->json() ?? [];
    }

    private function move(string $type, string $product, string $warehouse, float $quantity): void
    {
        $move = $this->call('POST', '/api/inventory/moves/create', ['type' => $type, 'productId' => $product, 'warehouseId' => $warehouse, 'quantity' => $quantity, 'unitCost' => 'receipt' === $type ? 500 : null, 'moveDate' => date('Y-m-d')], 201);
        $this->call('POST', "/api/inventory/moves/{$move['id']}/validate");
    }

    private function available(string $product, string $warehouse): float
    {
        $rows = $this->call('GET', "/api/inventory/stock?warehouseId={$warehouse}&productId={$product}")['data'] ?? [];

        return (float) ($rows[0]['quantity'] ?? 0);
    }

    public function testInventaireDUnEntrepot(): void
    {
        $uid = strtoupper(bin2hex(random_bytes(3)));
        $warehouse = $this->call('POST', '/api/inventory/warehouses/create', ['name' => 'Réserve '.$uid, 'code' => 'R'.$uid, 'active' => true], 201)['id'];
        $rice = $this->call('POST', '/api/products/create', ['name' => 'Riz '.$uid, 'sku' => 'RIZ-'.$uid, 'price' => 900], 201)['id'];
        $oil = $this->call('POST', '/api/products/create', ['name' => 'Huile '.$uid, 'sku' => 'HUI-'.$uid, 'price' => 1500], 201)['id'];
        $soap = $this->call('POST', '/api/products/create', ['name' => 'Savon '.$uid, 'sku' => 'SAV-'.$uid, 'price' => 300], 201)['id'];
        $this->move('receipt', $rice, $warehouse, 50);
        $this->move('receipt', $oil, $warehouse, 20);
        $this->move('receipt', $soap, $warehouse, 10);

        $count = $this->call('POST', '/api/inventory/counts/create', ['warehouseId' => $warehouse], 201);
        self::assertStringStartsWith('INV-', $count['reference']);
        self::assertSame(date('Y-m-d'), substr((string) $count['countDate'], 0, 10), 'Date du jour par défaut');
        $this->call('POST', "/api/inventory/counts/{$count['id']}/validate", [], 422);

        $this->call('POST', "/api/inventory/counts/{$count['id']}/fill");
        $byProduct = [];
        foreach ($this->call('GET', '/api/inventory/counts/'.$count['id'])['lines'] as $line) {
            $byProduct[$line['product']['id']] = $line;
        }
        self::assertCount(3, $byProduct);
        self::assertEquals(50, $byProduct[$rice]['expected']);
        self::assertEquals(500, $byProduct[$rice]['unitCost']);
        self::assertNull($byProduct[$rice]['difference'] ?? null);

        // Deuxième « Préparer » : rien en double ; ajout à la main d'un article déjà là refusé.
        $this->call('POST', "/api/inventory/counts/{$count['id']}/fill");
        self::assertCount(3, $this->call('GET', '/api/inventory/counts/'.$count['id'])['lines']);
        $this->call('POST', "/api/inventory/counts/{$count['id']}/lines", ['productId' => $rice], 422);

        // Comptage : 47 sacs de riz, 22 bidons d'huile ; savon pas compté.
        $this->call('PUT', '/api/inventory/counts/lines/'.$byProduct[$rice]['id'], ['counted' => 47]);
        $oilLine = $this->call('PUT', '/api/inventory/counts/lines/'.$byProduct[$oil]['id'], ['counted' => 22, 'notes' => 'Carton retrouvé']);
        self::assertEquals(2, $oilLine['difference']);
        self::assertEquals(1000, $oilLine['gapValue']);

        // Pendant le comptage, 5 sacs de riz sortent : l'écart est relu à la validation.
        $this->move('delivery', $rice, $warehouse, 5);
        $validated = $this->call('POST', "/api/inventory/counts/{$count['id']}/validate");
        self::assertSame('validated', $validated['status']);
        self::assertSame(2, $validated['gapCount']);

        self::assertEquals(47, $this->available($rice, $warehouse), 'Le stock suit le comptage');
        self::assertEquals(22, $this->available($oil, $warehouse));
        self::assertEquals(10, $this->available($soap, $warehouse), 'Article non compté laissé tel quel');
        $adjustments = array_filter($this->call('GET', "/api/inventory/moves?type=adjustment&warehouseId={$warehouse}")['data'], static fn (array $m): bool => str_contains((string) $m['origin'], $count['reference']));
        self::assertCount(2, $adjustments);

        // Figé.
        $this->call('PUT', '/api/inventory/counts/lines/'.$byProduct[$soap]['id'], ['counted' => 9], 422);
        $this->call('POST', "/api/inventory/counts/{$count['id']}/fill", [], 422);
        $this->call('POST', "/api/inventory/counts/{$count['id']}/cancel", [], 422);
    }
}
