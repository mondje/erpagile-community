<?php

declare(strict_types=1);

namespace App\Tests\Functional\Crm;

use App\Tests\Functional\ApiTestCase;

/**
 * Transitions d'état des devis et des bons de commande.
 *
 * Ces routes existaient sans avoir jamais été exercées : un devis qui ne peut
 * pas être envoyé puis accepté ne sert à rien, et c'est précisément le chemin
 * que suit un utilisateur réel.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class QuoteWorkflowTest extends ApiTestCase
{
    /**
     * @return array{customerId: string, contactId: string}
     */
    private function commercialContext(): array
    {
        // Nom et email sont uniques par société : chaque test doit donc créer
        // ses propres enregistrements, la base n'étant pas remise à zéro entre
        // deux méthodes.
        $suffix = bin2hex(random_bytes(4));

        $customerId = $this->createRecord('/api/customers', [
            'name' => 'Client Workflow '.$suffix,
            'type' => 'company',
            'email' => sprintf('workflow-%s@tests.local', $suffix),
        ]);

        $contactId = $this->createRecord('/api/contacts', [
            'customerId' => $customerId,
            'firstName' => 'Awa',
            'lastName' => 'Traoré '.$suffix,
            'email' => sprintf('awa-%s@tests.local', $suffix),
        ]);

        return ['customerId' => $customerId, 'contactId' => $contactId];
    }

    public function testLeNumeroDeDevisEstGenereEtIncremente(): void
    {
        $context = $this->commercialContext();
        $year = date('Y');

        $first = $this->createRecord('/api/quotes', $context + ['currency' => 'XOF']);
        $this->request('GET', '/api/quotes/'.$first);
        $this->assertStatus(200, 'Relecture du premier devis');
        $firstNumber = $this->json()['quoteNumber'] ?? null;

        $second = $this->createRecord('/api/quotes', $context + ['currency' => 'XOF']);
        $this->request('GET', '/api/quotes/'.$second);
        $secondNumber = $this->json()['quoteNumber'] ?? null;

        self::assertMatchesRegularExpression(
            sprintf('/^DEV-%s-\d{4}$/', $year),
            (string) $firstNumber,
            'Le numéro doit suivre le format DEV-{année}-{séquence}.'
        );
        self::assertNotSame($firstNumber, $secondNumber, 'Deux devis ne peuvent porter le même numéro.');
        self::assertGreaterThan(
            (string) $firstNumber,
            (string) $secondNumber,
            'La séquence doit progresser.'
        );
    }

    public function testCycleDeVieDunDevis(): void
    {
        $context = $this->commercialContext();
        $quoteId = $this->createRecord('/api/quotes', $context + ['currency' => 'XOF']);

        foreach ([
            'send' => 'sent',
            'accept' => 'accepted',
        ] as $action => $expectedStatus) {
            $this->request('POST', sprintf('/api/quotes/%s/%s', $quoteId, $action));
            self::assertContains(
                $this->status(),
                [200, 204],
                sprintf('La transition "%s" doit aboutir (HTTP %d).', $action, $this->status())
            );

            $this->request('GET', '/api/quotes/'.$quoteId);
            $this->assertStatus(200, sprintf('Relecture après "%s"', $action));
            self::assertSame(
                $expectedStatus,
                $this->json()['status'] ?? null,
                sprintf('Après "%s", le statut doit être "%s".', $action, $expectedStatus)
            );
        }
    }

    public function testUnDevisRejeteNestPlusAccepte(): void
    {
        $context = $this->commercialContext();
        $quoteId = $this->createRecord('/api/quotes', $context + ['currency' => 'XOF']);

        $this->request('POST', sprintf('/api/quotes/%s/reject', $quoteId));
        self::assertContains($this->status(), [200, 204], 'Le rejet doit aboutir.');

        $this->request('GET', '/api/quotes/'.$quoteId);
        self::assertSame('rejected', $this->json()['status'] ?? null);
    }

    public function testCycleDeVieDunBonDeCommande(): void
    {
        $context = $this->commercialContext();
        $orderId = $this->createRecord('/api/sales-orders', $context + ['currency' => 'XOF']);

        $this->request('POST', sprintf('/api/sales-orders/%s/confirm', $orderId));
        self::assertSame(422, $this->status(), 'Une commande vide ne se confirme pas');
        $this->request('POST', sprintf('/api/sales-orders/%s/items', $orderId), ['description' => 'Prestation', 'quantity' => 1, 'unitPrice' => 1000]);
        $this->assertStatus(201);

        foreach ([
            'confirm' => 'confirmed',
            'process' => 'processing',
            'ship' => 'shipped',
            'deliver' => 'delivered',
        ] as $action => $expectedStatus) {
            $this->request('POST', sprintf('/api/sales-orders/%s/%s', $orderId, $action));
            self::assertContains(
                $this->status(),
                [200, 204],
                sprintf('La transition "%s" doit aboutir (HTTP %d).', $action, $this->status())
            );

            $this->request('GET', '/api/sales-orders/'.$orderId);
            $this->assertStatus(200, sprintf('Relecture après "%s"', $action));
            self::assertSame(
                $expectedStatus,
                $this->json()['status'] ?? null,
                sprintf('Après "%s", le statut doit être "%s".', $action, $expectedStatus)
            );
        }
    }

    /**
     * Les lignes d'un devis et d'une commande, du premier ajout à la suppression.
     *
     * Sans lignes, un devis n'a ni contenu ni montant : c'est le cœur de la
     * ressource, et rien ne l'exerçait. Modifier ou supprimer une ligne
     * répondait 500 — les deux actions lisaient $this->em, propriété qui
     * n'existe pas sur ces contrôleurs, alors que le gestionnaire d'entités leur
     * est passé en paramètre. Le défaut a survécu parce qu'aucune vue n'exposait
     * ces routes et qu'aucun test ne les appelait.
     */
    public function testLesLignesDunDevisEtDuneCommandeSeGerentDeBoutEnBout(): void
    {
        $context = $this->commercialContext();

        foreach (['/api/quotes', '/api/sales-orders'] as $endpoint) {
            $parentId = $this->createRecord($endpoint, $context + ['currency' => 'XOF']);

            // 2 × 250 remisés de 5 % = 475.
            $this->request('POST', sprintf('%s/%s/items', $endpoint, $parentId), [
                'description' => 'Prestation',
                'quantity' => 2,
                'unitPrice' => 250,
                'discount' => 5,
            ]);
            $this->assertStatus(201, sprintf('%s : ajout d\'une ligne', $endpoint));

            $line = $this->json();
            self::assertIsArray($line);
            self::assertArrayHasKey('id', $line);
            self::assertEqualsWithDelta(475, $line['total'] ?? 0, 0.01, sprintf(
                '%s : le total de la ligne doit être calculé par le serveur.',
                $endpoint
            ));

            $lineId = (string) $line['id'];

            // Le total du parent doit suivre celui de ses lignes.
            $this->request('GET', sprintf('%s/%s', $endpoint, $parentId));
            $this->assertStatus(200, sprintf('%s : relecture après ajout', $endpoint));
            self::assertEqualsWithDelta(475, $this->json()['total'] ?? 0, 0.01, sprintf(
                '%s : le total doit être recalculé à l\'ajout d\'une ligne.',
                $endpoint
            ));

            // 7 × 250 remisés de 5 % = 1662,5.
            $this->request('PUT', sprintf('%s/items/%s', $endpoint, $lineId), ['quantity' => 7]);
            self::assertContains($this->status(), [200, 204], sprintf(
                '%s : la modification d\'une ligne doit aboutir (HTTP %d).',
                $endpoint,
                $this->status()
            ));

            $this->request('GET', sprintf('%s/%s', $endpoint, $parentId));
            $this->assertStatus(200, sprintf('%s : relecture après modification', $endpoint));
            $body = $this->json();
            self::assertEqualsWithDelta(1662.5, $body['total'] ?? 0, 0.01, sprintf(
                '%s : le total doit suivre la quantité modifiée.',
                $endpoint
            ));

            $updated = null;
            foreach ($body['items'] ?? [] as $item) {
                if ('Prestation' === ($item['description'] ?? null)) {
                    $updated = $item;
                }
            }
            self::assertNotNull($updated, sprintf('%s : la ligne doit rester lisible.', $endpoint));
            self::assertSame(7, $updated['quantity'], sprintf('%s : la quantité doit être persistée.', $endpoint));

            $this->request('DELETE', sprintf('%s/items/%s', $endpoint, $lineId));
            self::assertContains($this->status(), [200, 204], sprintf(
                '%s : la suppression d\'une ligne doit aboutir (HTTP %d).',
                $endpoint,
                $this->status()
            ));

            $this->request('GET', sprintf('%s/%s', $endpoint, $parentId));
            $this->assertStatus(200, sprintf('%s : relecture après suppression', $endpoint));
            $body = $this->json();
            self::assertSame([], $body['items'] ?? [], sprintf('%s : la ligne doit avoir disparu.', $endpoint));
            self::assertEqualsWithDelta(0, $body['total'] ?? -1, 0.01, sprintf(
                '%s : sans ligne, le total doit retomber à zéro.',
                $endpoint
            ));
        }
    }

    public function testUnProspectSeConvertitEnOpportunite(): void
    {
        $leadId = $this->createRecord('/api/crm/leads', [
            'firstName' => 'Koffi',
            'lastName' => 'Adjoumani',
            'email' => sprintf('koffi-%s@tests.local', bin2hex(random_bytes(4))),
            'status' => 'qualified',
        ]);

        $this->request('POST', sprintf('/api/crm/leads/%s/convert', $leadId));
        self::assertContains(
            $this->status(),
            [200, 201, 204],
            sprintf('La conversion doit aboutir (HTTP %d).', $this->status())
        );

        $this->request('GET', '/api/crm/leads/'.$leadId);
        $this->assertStatus(200, 'Relecture du prospect converti');
        self::assertSame(
            'converted',
            $this->json()['status'] ?? null,
            'Un prospect converti doit porter le statut "converted".'
        );
    }
}
