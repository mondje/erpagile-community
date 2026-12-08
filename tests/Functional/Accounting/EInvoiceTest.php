<?php

declare(strict_types=1);

namespace App\Tests\Functional\Accounting;

use App\Modules\Accounting\Application\EInvoice\EInvoicing;
use App\Modules\Accounting\Application\EInvoice\FneClient;
use App\Modules\Accounting\Domain\Entity\EInvoiceSettings;
use App\Tests\Functional\ApiTestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/**
 * Certification électronique (FNE, Côte d'Ivoire) contre une plateforme
 * simulée : réglages (clé chiffrée, jamais renvoyée), certification à la
 * comptabilisation (modèle B2B si le client a son identifiant fiscal, codes de
 * taxe du pack, paiement différé), référence et QR code sur la facture et son
 * PDF, refus noté puis certification relancée, avoir contre la facture
 * d'origine.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class EInvoiceTest extends ApiTestCase
{
    /** @var list<array{url: string, headers: array<string>, body: array<string, mixed>}> */
    private array $calls = [];

    private bool $refuseNext = false;

    private function platform(): void
    {
        $this->client->disableReboot();
        $mock = new MockHttpClient(function (string $method, string $url, array $options): MockResponse {
            $body = json_decode((string) ($options['body'] ?? '{}'), true) ?? [];
            $this->calls[] = ['url' => $url, 'headers' => $options['headers'] ?? [], 'body' => $body];
            if ($this->refuseNext) {
                $this->refuseNext = false;

                return new MockResponse(json_encode(['message' => 'Point of sale is not valid']), ['http_code' => 400]);
            }
            if (str_ends_with($url, '/refund')) {
                return new MockResponse(json_encode(['ncc' => '9502363N', 'reference' => 'A9502363N25000000002', 'token' => 'http://54.247.95.108/fr/verification/avoir-token', 'warning' => false, 'balance_sticker' => 178]), ['http_code' => 201]);
            }
            $items = array_map(static fn (int $i) => ['id' => 'item-'.$i], array_keys($body['items'] ?? []));

            return new MockResponse(json_encode([
                'ncc' => '9502363N', 'reference' => '9502363N25000000001', 'token' => 'http://54.247.95.108/fr/verification/019465c1-3f61-766c',
                'warning' => true, 'balance_sticker' => 179,
                'invoice' => ['id' => 'e2b2d8da-a532-4c08-9182-f5b428ca468d', 'items' => $items],
            ]));
        });
        static::getContainer()->set(FneClient::class, new FneClient($mock));
    }

    private function configure(): void
    {
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $company = $em->find(\App\Entity\Company::class, ($this->admin->getDefaultCompany() ?? $this->company)->getId());
        $company->setCountryCode('CI');
        static::getContainer()->get(EInvoicing::class)->settings($company);
        $em->flush();

        $this->request('GET', '/api/accounting/einvoice-settings');
        $settings = $this->json()['data'][0];
        self::assertSame('FNE', $settings['label']);
        if (!$settings['hasApiKey']) {
            $this->request('PUT', '/api/accounting/einvoice-settings/'.$settings['id'], ['enabled' => true]);
            self::assertSame(400, $this->status(), 'Activation refusée tant que les réglages sont incomplets');
        }
        $this->request('PUT', '/api/accounting/einvoice-settings/'.$settings['id'], [
            'enabled' => true, 'autoCertify' => true, 'apiKey' => 'cle-secrete-fne-123', 'pointOfSale' => 'Siège', 'establishment' => 'Abidjan Plateau', 'commercialMessage' => 'Merci de votre confiance',
        ]);
        $this->assertStatus(200);
        self::assertTrue($this->json()['hasApiKey']);
        self::assertStringNotContainsString('cle-secrete', (string) $this->client->getResponse()->getContent());
        $sealed = $em->getConnection()->fetchOne('SELECT api_key FROM acc_einvoice_settings WHERE id = ?', [$settings['id']]);
        self::assertStringStartsWith('v1.', (string) $sealed, 'Clé chiffrée en base');
    }

    private function invoice(string $customer, array $lines, string $type = 'customer_invoice', ?string $reference = null): string
    {
        $this->request('POST', '/api/accounting/invoices/create', ['type' => $type, 'customerId' => $customer, 'invoiceDate' => date('Y-m-d'), 'reference' => $reference]);
        $id = $this->json()['id'];
        foreach ($lines as [$description, $quantity, $price, $tax]) {
            $this->request('POST', "/api/accounting/invoices/{$id}/lines", ['description' => $description, 'quantity' => $quantity, 'unitPrice' => $price, 'taxRate' => $tax]);
        }

        return $id;
    }

    public function testCertificationALaComptabilisationEtAvoir(): void
    {
        $this->platform();
        $this->configure();
        $uid = bin2hex(random_bytes(3));
        $customer = $this->createRecord('/api/customers', ['name' => 'Société cliente '.$uid, 'type' => 'company', 'email' => "fne-{$uid}@client.ci", 'phone' => '07'.random_int(10000000, 99999999)]);
        $this->request('PUT', '/api/customers/'.$customer, ['taxId' => '9502363N']);
        $this->assertStatus(200);

        $invoice = $this->invoice($customer, [['Ordinateur portable', 2, 450000, 18], ['Formation', 1, 100000, 0]]);
        $this->request('POST', "/api/accounting/invoices/{$invoice}/post");
        $this->assertStatus(200);
        $posted = $this->json();
        self::assertSame('certified', $posted['certificationStatus']);
        self::assertSame('9502363N25000000001', $posted['certificationReference']);
        self::assertFalse($posted['certifiable']);

        $call = $this->calls[0];
        self::assertStringEndsWith('/ws/external/invoices/sign', $call['url']);
        self::assertContains('Authorization: Bearer cle-secrete-fne-123', $call['headers']);
        self::assertSame('sale', $call['body']['invoiceType']);
        self::assertSame('B2B', $call['body']['template']);
        self::assertSame('9502363N', $call['body']['clientNcc']);
        self::assertSame('deferred', $call['body']['paymentMethod']);
        self::assertSame(['Siège', 'Abidjan Plateau'], [$call['body']['pointOfSale'], $call['body']['establishment']]);
        self::assertSame([['TVA'], ['TVAC']], array_column($call['body']['items'], 'taxes'));
        self::assertSame(450000, (int) $call['body']['items'][0]['amount']);

        // PDF : numéro de certification et QR code.
        $this->request('GET', "/api/accounting/invoices/{$invoice}/pdf");
        $this->assertStatus(200);
        self::assertStringStartsWith('%PDF', (string) $this->client->getInternalResponse()->getContent());
        $this->request('GET', '/api/accounting/einvoice-settings');
        self::assertSame(179, $this->json()['data'][0]['stickerBalance']);

        // Déjà certifiée : refus.
        $this->request('POST', "/api/accounting/invoices/{$invoice}/certify");
        self::assertSame(422, $this->status());

        // Avoir sur la formation, contre la facture d'origine.
        $number = $posted['number'];
        $refund = $this->invoice($customer, [['Formation', 1, 100000, 0]], 'customer_refund', $number);
        $this->request('POST', "/api/accounting/invoices/{$refund}/post");
        $this->assertStatus(200);
        self::assertSame('certified', $this->json()['certificationStatus']);
        self::assertSame('A9502363N25000000002', $this->json()['certificationReference']);
        $last = end($this->calls);
        self::assertStringEndsWith('/external/invoices/e2b2d8da-a532-4c08-9182-f5b428ca468d/refund', $last['url']);
        self::assertSame([['id' => 'item-1', 'quantity' => 1]], array_map(static fn ($i) => ['id' => $i['id'], 'quantity' => (int) $i['quantity']], $last['body']['items']));
    }

    public function testRefusPuisCertificationRelancee(): void
    {
        $this->platform();
        $this->configure();
        $uid = bin2hex(random_bytes(3));
        $customer = $this->createRecord('/api/customers', ['name' => 'Particulier '.$uid, 'type' => 'individual', 'email' => "part-{$uid}@client.ci", 'phone' => '01'.random_int(10000000, 99999999)]);

        // Taux inconnu de la plateforme : comptabilisée, mais non certifiée, motif affiché.
        $odd = $this->invoice($customer, [['Article', 1, 1000, 5.5]]);
        $this->request('POST', "/api/accounting/invoices/{$odd}/post");
        $this->assertStatus(200);
        self::assertSame('posted', $this->json()['status']);
        self::assertSame('failed', $this->json()['certificationStatus']);
        self::assertStringContainsString('5.5', (string) $this->json()['certificationError']);
        self::assertCount(0, $this->calls);

        // Refus de la plateforme, puis « Certifier la facture ».
        $invoice = $this->invoice($customer, [['Prestation', 1, 50000, 18]]);
        $this->refuseNext = true;
        $this->request('POST', "/api/accounting/invoices/{$invoice}/post");
        $this->assertStatus(200);
        self::assertSame('failed', $this->json()['certificationStatus']);
        self::assertStringContainsString('Point of sale is not valid', (string) $this->json()['certificationError']);
        self::assertSame('B2C', $this->calls[0]['body']['template']);
        self::assertArrayNotHasKey('clientNcc', $this->calls[0]['body']);
        $this->request('POST', "/api/accounting/invoices/{$invoice}/certify");
        $this->assertStatus(200);
        self::assertSame('certified', $this->json()['certificationStatus']);
        self::assertNull($this->json()['certificationError'] ?? null);
    }

    public function testPaysSansCertification(): void
    {
        $em = static::getContainer()->get(\Doctrine\ORM\EntityManagerInterface::class);
        $company = $em->find(\App\Entity\Company::class, ($this->admin->getDefaultCompany() ?? $this->company)->getId());
        $previous = $company->getCountryCode();
        $company->setCountryCode('FR');
        $em->flush();
        try {
            self::assertNull(static::getContainer()->get(EInvoicing::class)->settings($company));
        } finally {
            $company->setCountryCode($previous);
            $em->flush();
        }
        self::assertTrue(class_exists(EInvoiceSettings::class));
    }
}
