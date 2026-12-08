<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Core\Document\PdfRenderer;
use App\Tests\Functional\ApiTestCase;

/**
 * Documents PDF : chaque document commercial se télécharge, dans la langue
 * demandée, avec le montant en lettres.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DocumentPdfTest extends ApiTestCase
{
    private function uid(): string
    {
        return substr(bin2hex(random_bytes(4)), 0, 8);
    }

    private function create(string $uri, array $payload): array
    {
        $this->request('POST', $uri, $payload);
        $this->assertStatus(201, $uri);

        return $this->json() ?? [];
    }

    private function assertPdf(string $uri, string $context): string
    {
        $this->request('GET', $uri);
        $this->assertStatus(200, $context);
        $response = $this->client->getResponse();
        self::assertSame('application/pdf', $response->headers->get('Content-Type'), $context);
        self::assertStringStartsWith('%PDF-', (string) $response->getContent(), $context);
        self::assertStringContainsString('inline', (string) $response->headers->get('Content-Disposition'), $context);

        return (string) $response->getContent();
    }

    public function testFactureDevisEtBonsDeCommandeSeTelechargentEnPdf(): void
    {
        $uid = $this->uid();
        $customer = $this->create('/api/customers/create', ['name' => 'Client '.$uid, 'email' => $uid.'@client.ci', 'type' => 'company'])['id'];
        $product = $this->create('/api/products/create', ['name' => 'Article '.$uid, 'sku' => 'PDF-'.$uid, 'price' => 450000, 'cost' => 300000])['id'];

        $invoice = $this->create('/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => date('Y-m-d')]);
        $this->create("/api/accounting/invoices/{$invoice['id']}/lines", ['productId' => $product, 'description' => 'Licence', 'quantity' => 2, 'unitPrice' => 450000, 'taxRate' => 18]);
        $this->assertPdf("/api/accounting/invoices/{$invoice['id']}/pdf", 'Facture');

        $this->request('GET', "/api/accounting/invoices/{$invoice['id']}/pdf?download=1&lang=en");
        $this->assertStatus(200);
        self::assertStringContainsString('attachment', (string) $this->client->getResponse()->headers->get('Content-Disposition'));
        self::assertStringContainsString('Invoice-', (string) $this->client->getResponse()->headers->get('Content-Disposition'), 'Nom de fichier dans la langue demandée');

        $supplier = $this->create('/api/purchase/suppliers/create', ['name' => 'Fournisseur '.$uid])['id'];
        $order = $this->create('/api/purchase/orders/create', ['supplierId' => $supplier, 'orderDate' => date('Y-m-d')]);
        $this->create("/api/purchase/orders/{$order['id']}/lines", ['productId' => $product, 'description' => 'Réassort', 'quantity' => 5, 'unitPrice' => 300000, 'taxRate' => 18]);
        $this->assertPdf("/api/purchase/orders/{$order['id']}/pdf", 'Bon de commande');

        $this->request('GET', '/api/quotes?limit=1');
        $quotes = $this->json()['data'] ?? $this->json() ?? [];
        if ([] !== $quotes) {
            $this->assertPdf("/api/quotes/{$quotes[0]['id']}/pdf", 'Devis');
        }

        $this->request('GET', '/api/accounting/invoices/00000000-0000-0000-0000-000000000000/pdf');
        $this->assertStatus(404, 'Document inexistant');
    }

    public function testLeMontantEnLettresSuitLaLangueEtLaDevise(): void
    {
        if (!class_exists(\NumberFormatter::class)) {
            self::markTestSkipped('Extension intl absente.');
        }

        /** @var PdfRenderer $renderer */
        $renderer = static::getContainer()->get(PdfRenderer::class);

        self::assertSame('Un million soixante-deux mille francs CFA', $renderer->amountInWords(1062000, 'XOF', 'fr'));
        self::assertSame('Un franc CFA', $renderer->amountInWords(1, 'XOF', 'fr'));
        self::assertSame('Douze euros et cinquante centimes', $renderer->amountInWords(12.5, 'EUR', 'fr'));
        self::assertSame('One thousand two hundred thirty-four CFA francs', $renderer->amountInWords(1234, 'XOF', 'en'));
    }
}
