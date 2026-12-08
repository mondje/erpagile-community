<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Tests\Functional\ApiTestCase;

/**
 * Logo de la société (dépôt contrôlé, imprimé sur les PDF) et envoi d'une
 * facture par email, PDF joint.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class InvoiceSendTest extends ApiTestCase
{
    /** PNG 1×1 valide. */
    private const PNG = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

    public function testLeLogoSeDeposeSImprimeEtSeRetire(): void
    {
        $uid = bin2hex(random_bytes(3));
        $this->request('POST', '/api/companies/create', ['name' => 'Logo '.$uid, 'countryCode' => 'CI', 'logo' => self::PNG]);
        $this->assertStatus(201);
        $company = $this->json();
        self::assertMatchesRegularExpression('#^/uploads/logos/[0-9a-f]{24}\.png$#', (string) $company['logo']);
        $file = static::getContainer()->getParameter('app.uploads_path').substr($company['logo'], strlen('/uploads'));
        self::assertFileExists($file);

        // Le PDF embarque le logo : dompdf l'écrit comme une image du document.
        $entity = $this->em->getRepository(\App\Entity\Company::class)->find($company['id']);
        $pdf = static::getContainer()->get(\App\Core\Document\PdfRenderer::class)->render(new \App\Core\Document\PrintableDocument('invoice', 'FAC-TEST', 'XOF'), $entity);
        self::assertStringStartsWith('%PDF', $pdf);
        self::assertStringContainsString('/Subtype /Image', $pdf, 'Logo présent dans le PDF');

        $this->request('PUT', '/api/companies/'.$company['id'], ['logo' => 'data:image/png;base64,'.base64_encode('<?php echo 1;')]);
        self::assertSame(400, $this->status(), 'Un faux PNG est refusé');
        $this->request('PUT', '/api/companies/'.$company['id'], ['logo' => '/etc/passwd']);
        self::assertSame(400, $this->status(), 'Un chemin n\'est pas une image');

        $this->request('PUT', '/api/companies/'.$company['id'], ['logo' => null]);
        $this->assertStatus(200);
        self::assertNull($this->json()['logo'] ?? null);
        self::assertFileDoesNotExist($file, 'Ancien logo supprimé du disque');
    }

    public function testUneFactureComptabiliseeSEnvoieAuClientPdfJoint(): void
    {
        $uid = bin2hex(random_bytes(3));
        $customer = $this->createRecord('/api/customers', ['name' => 'Client mail '.$uid, 'type' => 'company', 'email' => "factures-{$uid}@client.ci"]);
        $this->request('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => date('Y-m-d')]);
        $invoice = $this->json();
        $this->request('POST', "/api/accounting/invoices/{$invoice['id']}/lines", ['description' => 'Prestation', 'quantity' => 1, 'unitPrice' => 100000, 'taxRate' => 18]);

        $this->request('POST', "/api/accounting/invoices/{$invoice['id']}/send");
        self::assertSame(422, $this->status(), 'Un brouillon ne s\'envoie pas');

        $this->request('POST', "/api/accounting/invoices/{$invoice['id']}/post");
        $this->assertStatus(200);
        $number = $this->json()['number'];

        $this->request('POST', "/api/accounting/invoices/{$invoice['id']}/send", ['message' => 'Merci pour votre confiance.']);
        $this->assertStatus(200);
        self::assertNotNull($this->json()['sentAt']);
        self::assertSame("factures-{$uid}@client.ci", $this->json()['sentTo']);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'to', "factures-{$uid}@client.ci");
        self::assertEmailHtmlBodyContains($email, $number);
        self::assertEmailHtmlBodyContains($email, 'Merci pour votre confiance.');
        self::assertEmailAttachmentCount($email, 1);
        self::assertStringStartsWith('%PDF', $email->getAttachments()[0]->getBody());

        $this->request('POST', "/api/accounting/invoices/{$invoice['id']}/send", ['to' => 'pas-une-adresse']);
        self::assertSame(422, $this->status());
    }

    public function testUneFactureEchueSeRelanceAvecLeResteDu(): void
    {
        $uid = bin2hex(random_bytes(3));
        $customer = $this->createRecord('/api/customers', ['name' => 'Client relance '.$uid, 'type' => 'company', 'email' => "compta-{$uid}@client.ci"]);
        $this->request('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => date('Y-m-d', strtotime('-45 days')), 'dueDate' => date('Y-m-d', strtotime('-15 days'))]);
        $invoice = $this->json();
        $this->request('POST', "/api/accounting/invoices/{$invoice['id']}/lines", ['description' => 'Maintenance', 'quantity' => 1, 'unitPrice' => 100000, 'taxRate' => 18]);

        $this->request('POST', "/api/accounting/invoices/{$invoice['id']}/remind");
        self::assertSame(422, $this->status(), 'Un brouillon ne se relance pas');

        $this->request('POST', "/api/accounting/invoices/{$invoice['id']}/post");
        $this->assertStatus(200);
        self::assertTrue($this->json()['overdue']);
        $number = $this->json()['number'];
        $this->request('GET', '/api/accounting/invoices?overdue=true&q='.urlencode((string) $number));
        self::assertContains($invoice['id'], array_column($this->json()['data'], 'id'));

        $this->request('POST', "/api/accounting/invoices/{$invoice['id']}/remind", ['message' => 'Merci de régulariser.']);
        $this->assertStatus(200);
        self::assertSame(1, $this->json()['reminderCount']);
        self::assertNotNull($this->json()['lastReminderAt']);

        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertEmailAddressContains($email, 'to', "compta-{$uid}@client.ci");
        self::assertStringStartsWith('Reminder', (string) $email->getSubject());
        self::assertEmailHtmlBodyContains($email, 'Balance due');
        self::assertEmailHtmlBodyContains($email, date('Y-m-d', strtotime('-15 days')));
        self::assertEmailAttachmentCount($email, 1);

        $this->request('POST', "/api/accounting/invoices/{$invoice['id']}/remind");
        $this->assertStatus(200);
        self::assertSame(2, $this->json()['reminderCount']);
    }
}
