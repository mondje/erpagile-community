<?php

declare(strict_types=1);

namespace App\Tests\Functional\Accounting;

use App\Core\Schedule\JobResult;
use App\Core\Schedule\Scheduler;
use App\Tests\Functional\ApiTestCase;

/**
 * Facturation récurrente : contrat, activation, rattrapage des échéances par
 * la tâche automatique (factures comptabilisées, période dans les notes,
 * jamais deux fois la même échéance), « Facturer maintenant » en avance,
 * rythme figé une fois facturé, envoi automatique, suspension et fin.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class RecurringInvoiceTest extends ApiTestCase
{
    private const API = '/api/accounting/recurring-invoices';

    private function contract(array $payload, float $price = 50000): string
    {
        $uid = bin2hex(random_bytes(3));
        $customer = $this->createRecord('/api/customers', ['name' => 'Client abonné '.$uid, 'type' => 'company', 'email' => "abonne-{$uid}@client.ci"]);
        $id = $this->createRecord(self::API, $payload + ['name' => 'Maintenance '.$uid, 'customerId' => $customer, 'frequency' => 'monthly']);
        $this->request('POST', self::API."/{$id}/lines", ['description' => 'Forfait de maintenance', 'quantity' => 1, 'unitPrice' => $price, 'taxRate' => 18]);
        $this->assertStatus(201);

        return $id;
    }

    private function scheduler(): Scheduler
    {
        return static::getContainer()->get(Scheduler::class);
    }

    public function testRattrapageParLaTacheEtFacturationEnAvance(): void
    {
        // Départ deux mois plus tôt, sans changer d'exercice.
        $start = max(strtotime(date('Y').'-01-01'), strtotime('-2 months'));
        $id = $this->contract(['startDate' => date('Y-m-d', $start), 'dueDays' => 15, 'notes' => 'Intervention sous 48 h.']);
        $this->request('GET', self::API."/{$id}");
        $contract = $this->json();
        self::assertStringStartsWith('ABO-', $contract['number']);
        self::assertSame('draft', $contract['status']);
        self::assertSame(59000.0, (float) $contract['total']);
        self::assertSame(date('Y-m-d', $start), substr((string) $contract['nextDate'], 0, 10));

        // Brouillon : la tâche ne l'émet pas.
        $this->scheduler()->runNow('accounting.recurring_invoices');
        $this->request('GET', '/api/accounting/invoices?recurringId='.$id);
        self::assertCount(0, $this->json()['data']);

        $this->request('POST', self::API."/{$id}/activate");
        $this->assertStatus(200);
        $result = $this->scheduler()->runNow('accounting.recurring_invoices');
        self::assertSame(JobResult::OK, $result->status);

        $this->request('GET', self::API."/{$id}");
        $contract = $this->json();
        $issued = $contract['occurrences'];
        self::assertGreaterThanOrEqual(1, $issued);
        self::assertGreaterThan(date('Y-m-d'), substr((string) $contract['nextDate'], 0, 10), 'Toutes les échéances arrivées sont facturées');
        self::assertNull($contract['lastError'] ?? null);

        $this->request('GET', '/api/accounting/invoices?recurringId='.$id.'&sort=invoiceDate&order=asc');
        $invoices = $this->json()['data'];
        self::assertCount($issued, $invoices);
        self::assertSame(date('Y-m-d', $start), substr((string) $invoices[0]['invoiceDate'], 0, 10));
        foreach ($invoices as $invoice) {
            self::assertSame('posted', $invoice['status']);
            self::assertNotEmpty($invoice['number']);
            self::assertSame(59000.0, (float) $invoice['total']);
        }
        self::assertSame($invoices[$issued - 1]['number'], $contract['lastInvoiceNumber']);
        $this->request('GET', '/api/accounting/invoices/'.$invoices[0]['id']);
        $first = $this->json();
        self::assertStringContainsString('Intervention sous 48 h.', (string) $first['notes']);
        self::assertStringContainsString('Période du', (string) $first['notes'], 'Période dans la langue de la société');
        self::assertSame($contract['number'], $first['reference']);
        self::assertSame(date('Y-m-d', strtotime('+15 days', $start)), substr((string) $first['dueDate'], 0, 10));

        // Relancée : rien de plus.
        self::assertSame(JobResult::IDLE, $this->scheduler()->runNow('accounting.recurring_invoices')->status);
        $this->request('GET', '/api/accounting/invoices?recurringId='.$id);
        self::assertCount($issued, $this->json()['data']);

        // Déjà facturé : il se termine, il ne se supprime pas.
        $this->request('DELETE', self::API."/{$id}");
        self::assertSame(422, $this->status());

        // Rythme figé une fois facturé.
        $this->request('PUT', self::API."/{$id}", ['frequency' => 'quarterly']);
        self::assertContains($this->status(), [400, 422]);
        $this->request('PUT', self::API."/{$id}", ['dueDays' => 20]);
        $this->assertStatus(200);

        // Facturer maintenant : rien d'arrivé, la prochaine part en avance.
        $next = substr((string) $contract['nextDate'], 0, 10);
        $this->request('POST', self::API."/{$id}/generate");
        $this->assertStatus(201);
        $body = $this->json();
        self::assertCount(1, $body['invoices']);
        self::assertSame($next, $body['invoices'][0]['invoiceDate']);
        self::assertSame('Invoice issued.', $body['message']);
        $this->request('GET', self::API."/{$id}");
        self::assertSame($issued + 1, $this->json()['occurrences']);

        // Suspendu : ni la tâche, ni « Facturer maintenant ».
        $this->request('POST', self::API."/{$id}/pause");
        $this->assertStatus(200);
        $this->request('POST', self::API."/{$id}/generate");
        self::assertSame(422, $this->status());
        $this->request('POST', self::API."/{$id}/end");
        $this->assertStatus(200);
        $this->request('POST', self::API."/{$id}/lines", ['description' => 'Ajout', 'quantity' => 1, 'unitPrice' => 10]);
        self::assertSame(422, $this->status(), 'Contrat terminé : lignes figées');
    }

    public function testEnvoiAutomatiqueEtFinDuContrat(): void
    {
        $today = date('Y-m-d');
        $this->request('POST', self::API.'/create', ['name' => 'Envoi sans compta', 'customerId' => null, 'frequency' => 'monthly', 'autoPost' => false, 'autoSend' => true]);
        self::assertSame(400, $this->status());

        $id = $this->contract(['startDate' => $today, 'endDate' => $today, 'autoSend' => true, 'frequency' => 'yearly']);
        $this->request('POST', self::API."/{$id}/activate");
        $this->assertStatus(200);
        $this->scheduler()->runNow('accounting.recurring_invoices');
        $sent = array_filter(self::getMailerEvents(), static fn ($e) => !$e->isQueued() && str_contains(implode(',', array_map(static fn ($a) => $a->getAddress(), $e->getMessage()->getTo())), 'abonne-'));
        self::assertCount(1, $sent, 'Facture envoyée au client');

        $this->request('GET', self::API."/{$id}");
        $contract = $this->json();
        self::assertSame('ended', $contract['status'], 'Dernière échéance facturée : contrat terminé');
        self::assertNull($contract['nextDate'] ?? null);
        $this->request('POST', self::API."/{$id}/activate");
        self::assertSame(422, $this->status());
    }

    public function testActivationRefuseeSansMontant(): void
    {
        $id = $this->contract(['startDate' => date('Y-m-d')], 0);
        $this->request('POST', self::API."/{$id}/activate");
        self::assertSame(422, $this->status());
        $this->request('DELETE', self::API."/{$id}");
        self::assertSame(204, $this->status(), 'Jamais facturé : supprimable');
    }
}
