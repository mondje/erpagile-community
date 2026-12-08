<?php

declare(strict_types=1);

namespace App\Tests\Functional\Crm;

use App\Tests\Functional\ApiTestCase;

/**
 * Portail client : invitation par email, lien à usage unique échangé contre
 * une session, rubriques limitées aux pièces du client (devis, commandes,
 * factures, contrats, assistance), PDF, acceptation d'un devis, ticket ouvert
 * depuis le portail, demande de lien muette, accès fermé = session coupée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PortalTest extends ApiTestCase
{
    private ?string $portalToken = null;

    private function portal(string $method, string $uri, ?array $payload = null): void
    {
        $this->client->request($method, '/system/portal'.$uri, server: array_filter([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_ACCEPT_LANGUAGE' => 'fr',
            'HTTP_X_PORTAL_TOKEN' => $this->portalToken,
        ]), content: null === $payload ? null : json_encode($payload, JSON_THROW_ON_ERROR));
    }

    /** Lien du dernier email envoyé à cette adresse. */
    private function linkTokenFor(string $email): string
    {
        $messages = array_values(array_filter(self::getMailerMessages(), static fn ($m) => $m->getTo()[0]->getAddress() === $email));
        self::assertNotEmpty($messages, 'Email reçu');
        $html = (string) end($messages)->getHtmlBody();
        self::assertSame(1, preg_match('#/portal/login\?token=([A-Za-z0-9_-]{40,})#', $html, $m), 'Lien de connexion dans l\'email');

        return $m[1];
    }

    private function customer(string $label): array
    {
        $uid = bin2hex(random_bytes(3));
        $email = "portail-{$uid}@client.ci";
        $id = $this->createRecord('/api/customers', ['name' => $label.' '.$uid, 'type' => 'company', 'email' => $email]);

        return [$id, $email];
    }

    private function postedInvoice(string $customer): string
    {
        $this->request('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => date('Y-m-d', strtotime('-40 days')), 'dueDate' => date('Y-m-d', strtotime('-10 days'))]);
        $invoice = $this->json()['id'];
        $this->request('POST', "/api/accounting/invoices/{$invoice}/lines", ['description' => 'Prestation', 'quantity' => 1, 'unitPrice' => 100000, 'taxRate' => 18]);
        $this->request('POST', "/api/accounting/invoices/{$invoice}/post");
        $this->assertStatus(200);

        return $invoice;
    }

    public function testParcoursDuClient(): void
    {
        [$customer, $email] = $this->customer('Client portail');
        [$other] = $this->customer('Autre client');
        $mine = $this->postedInvoice($customer);
        $theirs = $this->postedInvoice($other);
        $contact = $this->createRecord('/api/contacts', ['customerId' => $customer, 'firstName' => 'Awa', 'lastName' => 'Koné '.bin2hex(random_bytes(3)), 'email' => 'awa-'.bin2hex(random_bytes(3)).'@client.ci']);
        $quote = $this->createRecord('/api/quotes', ['customerId' => $customer, 'contactId' => $contact, 'currency' => 'XOF', 'subject' => 'Renouvellement du parc']);
        $this->request('POST', "/api/quotes/{$quote}/send");
        $draftQuote = $this->createRecord('/api/quotes', ['customerId' => $customer, 'contactId' => $contact, 'currency' => 'XOF', 'subject' => 'Brouillon interne']);

        // L'entreprise ouvre l'accès : l'email du client est repris, puis l'invitation part.
        $access = $this->createRecord('/api/crm/portal-accesses', ['customerId' => $customer]);
        $this->request('GET', '/api/crm/portal-accesses/'.$access);
        self::assertSame($email, $this->json()['email']);
        $this->request('POST', "/api/crm/portal-accesses/{$access}/invite");
        $this->assertStatus(200);
        self::assertNotNull($this->json()['invitedAt'] ?? null);
        $link = $this->linkTokenFor($email);

        // Sans session : rien.
        $this->portal('GET', '/me');
        self::assertSame(401, $this->status());

        // Le lien ouvre une session, une seule fois.
        $this->portal('POST', '/session', ['token' => $link]);
        $this->assertStatus(200);
        $session = $this->json();
        self::assertStringStartsWith('Client portail', $session['customer']['name']);
        $this->portalToken = $session['token'];
        $this->portal('POST', '/session', ['token' => $link]);
        self::assertSame(401, $this->client->getResponse()->getStatusCode(), 'Lien déjà utilisé');

        $this->portal('GET', '/me');
        $this->assertStatus(200);
        $sections = array_column($this->json()['sections'], null, 'code');
        foreach (['quotes', 'orders', 'invoices', 'contracts', ...(self::hasModule('helpdesk') ? ['tickets'] : [])] as $code) {
            self::assertArrayHasKey($code, $sections);
        }
        self::assertSame('Factures', $sections['invoices']['label']);
        self::assertSame(1, $sections['invoices']['pending']);
        self::assertSame(1, $sections['quotes']['count'], 'Le brouillon reste interne');
        if (self::hasModule('helpdesk')) {
            self::assertTrue($sections['tickets']['canCreate']);
        } else {
            self::assertArrayNotHasKey('tickets', $sections, 'Section of a module that is not installed');
        }

        // Ses factures seulement, PDF compris.
        $this->portal('GET', '/sections/invoices');
        $invoices = $this->json()['data'];
        self::assertCount(1, $invoices);
        self::assertSame($mine, $invoices[0]['id']);
        self::assertSame('overdue', $invoices[0]['status']);
        self::assertSame(118000.0, (float) $invoices[0]['amountDue']);
        $this->portal('GET', "/sections/invoices/{$mine}/pdf");
        $this->assertStatus(200);
        self::assertStringStartsWith('%PDF', (string) $this->client->getInternalResponse()->getContent());
        $this->portal('GET', "/sections/invoices/{$theirs}/pdf");
        self::assertSame(404, $this->status(), 'Facture d\'un autre client');

        // Devis : accepté en ligne, une fois.
        $this->portal('GET', '/sections/quotes');
        $item = $this->json()['data'][0];
        self::assertSame(['accept', 'reject'], array_column($item['actions'], 'code'));
        $this->portal('POST', "/sections/quotes/{$draftQuote}/accept");
        self::assertSame(404, $this->status(), 'Brouillon invisible');
        $this->portal('POST', "/sections/quotes/{$quote}/accept");
        $this->assertStatus(200);
        $this->request('GET', '/api/quotes/'.$quote);
        self::assertSame('accepted', $this->json()['status']);
        $this->request('GET', '/api/notifications?unread=1');
        self::assertStringContainsString('accepted quote', $this->json()['data'][0]['text'], 'Le créateur du devis est prévenu');
        self::assertSame('/crm/quotes/'.$quote, $this->json()['data'][0]['route']);
        $this->portal('POST', "/sections/quotes/{$quote}/accept");
        self::assertSame(422, $this->status());

        if (self::hasModule('helpdesk')) {
            // Assistance : ticket ouvert depuis le portail.
            $this->portal('POST', '/sections/tickets', ['subject' => 'Imprimante en panne', 'description' => 'Elle n\'imprime plus depuis ce matin.', 'type' => 'incident']);
            self::assertSame(201, $this->status());
            $ticket = $this->json();
            self::assertStringStartsWith('SAV-', $ticket['number']);
            $this->request('GET', '/api/helpdesk/tickets/'.$ticket['id']);
            self::assertSame('portal', $this->json()['channel']);
            self::assertSame($email, $this->json()['contactEmail']);
            $this->portal('POST', '/sections/tickets', ['subject' => '']);
            self::assertSame(422, $this->status());
        }

        // Accès fermé : la session tombe.
        $this->request('PUT', '/api/crm/portal-accesses/'.$access, ['enabled' => false]);
        $this->assertStatus(200);
        $this->portal('GET', '/me');
        self::assertSame(401, $this->status());
    }

    public function testDemandeDeLienMuette(): void
    {
        [$customer, $email] = $this->customer('Client lien');
        $this->createRecord('/api/crm/portal-accesses', ['customerId' => $customer]);

        $this->portal('POST', '/login', ['email' => 'inconnu-'.bin2hex(random_bytes(3)).'@nulle-part.ci']);
        self::assertSame(202, $this->status());
        $unknown = $this->json()['message'];
        self::assertCount(0, self::getMailerMessages());

        $this->portal('POST', '/login', ['email' => strtoupper($email)]);
        self::assertSame(202, $this->status());
        self::assertSame($unknown, $this->json()['message'], 'Même réponse : l\'existence de l\'accès ne se devine pas');
        $link = $this->linkTokenFor($email);
        $this->portal('POST', '/session', ['token' => $link]);
        $this->assertStatus(200);

        $this->portal('POST', '/login', ['email' => 'pas une adresse']);
        self::assertSame(400, $this->status());
    }
}
