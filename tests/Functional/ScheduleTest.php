<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Core\Schedule\JobResult;
use App\Core\Schedule\Scheduler;
use App\Entity\User;
use App\Shared\Enum\UserType;

/**
 * Tâches automatiques : liste et réglages réservés aux administrateurs,
 * fréquences et options contrôlées, exécution demandée jouée au passage
 * suivant (même désactivée), signe de vie, journal ; entretiens préventifs
 * préparés une seule fois, relances de factures échues espacées et bornées.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ScheduleTest extends ApiTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Réglages par défaut à chaque test (la table survit d'un test à l'autre).
        $this->em->getConnection()->executeStatement('DELETE FROM scheduled_jobs');
    }

    private function scheduler(): Scheduler
    {
        return static::getContainer()->get(Scheduler::class);
    }

    public function testReglagesEtExecutionDemandee(): void
    {
        $this->requireModules('maintenance');

        $uid = bin2hex(random_bytes(3));
        $company = $this->admin->getDefaultCompany() ?? $this->company;
        $user = (new User())->setEmail("planif.{$uid}@example.com")->setUsername("planif_{$uid}")->setFirstName('Plan')->setLastName('Ificateur')
            ->setUserType(UserType::USER)->setPassword('x')->setDefaultCompany($company);
        $user->addAuthorizedCompany($company);
        $this->em->persist($user);
        $this->em->flush();

        // Réservé aux administrateurs.
        $this->requestAs($this->tokenFor($user), 'GET', '/api/system/schedule');
        self::assertSame(403, $this->status());
        $this->request('GET', '/api/system/schedule');
        $this->assertStatus(200);
        $jobs = array_column($this->json()['jobs'], null, 'name');
        foreach (['backup.daily', 'license.sync', 'audit.purge', 'maintenance.preventive', 'estate.rent_calls', 'accounting.invoice_reminders'] as $name) {
            self::assertArrayHasKey($name, $jobs);
        }
        self::assertFalse($jobs['accounting.invoice_reminders']['enabled'], 'Les relances écrivent aux clients : désactivées au départ');
        self::assertSame('Daily backup', $jobs['backup.daily']['label'], 'Libellés traduits dans la langue de la requête');
        self::assertSame('keep', $jobs['backup.daily']['options'][0]['name']);

        // Fréquence et options contrôlées.
        $this->request('PUT', '/api/system/schedule/backup.daily', ['rule' => 'daily:25:00']);
        self::assertSame(400, $this->status());
        $this->request('PUT', '/api/system/schedule/backup.daily', ['options' => ['keep' => 0]]);
        self::assertSame(400, $this->status());
        $this->request('PUT', '/api/system/schedule/backup.daily', ['options' => ['inconnu' => 3]]);
        self::assertSame(400, $this->status());
        $this->request('PUT', '/api/system/schedule/inconnue.tache', ['enabled' => true]);
        self::assertSame(404, $this->status());
        $this->request('PUT', '/api/system/schedule/backup.daily', ['rule' => 'daily:03:15', 'options' => ['keep' => 30]]);
        $this->assertStatus(200);
        $backup = array_column($this->json()['jobs'], null, 'name')['backup.daily'];
        self::assertSame('daily:03:15', $backup['rule']);
        self::assertSame(30, $backup['options'][0]['value']);
        self::assertStringContainsString('T03:15:00', (string) $backup['nextRunAt']);

        // Entretien dû : la tâche désactivée, demandée, est jouée au passage suivant.
        $this->request('PUT', '/api/system/schedule/maintenance.preventive', ['enabled' => false]);
        $equipment = $this->createRecord('/api/maintenance/equipment', ['code' => 'SCH-'.$uid, 'name' => 'Climatiseur planifié']);
        $plan = $this->createRecord('/api/maintenance/plans', ['equipmentId' => $equipment, 'name' => 'Filtres '.$uid, 'intervalDays' => 30, 'startDate' => date('Y-m-d')]);
        self::assertArrayNotHasKey('maintenance.preventive', $this->scheduler()->runDue() ?? [], 'Désactivée et non demandée : rien');
        $this->request('POST', '/api/system/schedule/maintenance.preventive/run');
        self::assertSame(202, $this->status());
        $results = $this->scheduler()->runDue();
        self::assertSame(JobResult::OK, $results['maintenance.preventive']->status);
        $this->request('GET', '/api/maintenance/requests?planId='.$plan);
        self::assertCount(1, $this->json()['data']);
        self::assertArrayNotHasKey('maintenance.preventive', $this->scheduler()->runDue() ?? [], 'Demande consommée');
        // Une deuxième exécution ne double pas l'intervention.
        $this->scheduler()->runNow('maintenance.preventive');
        $this->request('GET', '/api/maintenance/requests?planId='.$plan);
        self::assertCount(1, $this->json()['data']);

        // Signe de vie et journal lisible.
        $this->request('GET', '/api/system/schedule');
        self::assertTrue($this->json()['alive']);
        $this->request('GET', '/api/system/schedule/runs?job=maintenance.preventive');
        $runs = $this->json()['data'];
        self::assertSame('manual', $runs[0]['trigger']);
        self::assertSame('requested', $runs[1]['trigger']);
        self::assertStringContainsString('prepared', $runs[1]['message']);
        $this->request('GET', '/api/system/schedule/runs?job=inconnue.tache');
        self::assertSame(404, $this->status());
    }

    public function testRelancesDesFacturesEchues(): void
    {
        $uid = bin2hex(random_bytes(3));
        $customer = $this->createRecord('/api/customers', ['name' => 'Client en retard '.$uid, 'type' => 'company', 'email' => "retard-{$uid}@client.ci"]);
        $this->request('POST', '/api/accounting/invoices/create', ['type' => 'customer_invoice', 'customerId' => $customer, 'invoiceDate' => date('Y-m-d', strtotime('-40 days')), 'dueDate' => date('Y-m-d', strtotime('-10 days'))]);
        $invoice = $this->json()['id'];
        $this->request('POST', "/api/accounting/invoices/{$invoice}/lines", ['description' => 'Maintenance annuelle', 'quantity' => 1, 'unitPrice' => 120000, 'taxRate' => 18]);
        $this->request('POST', "/api/accounting/invoices/{$invoice}/post");
        $this->assertStatus(200);

        $this->request('PUT', '/api/system/schedule/accounting.invoice_reminders', ['enabled' => true, 'options' => ['afterDays' => 5, 'everyDays' => 7, 'maxReminders' => 2]]);
        $this->assertStatus(200);
        $result = $this->scheduler()->runNow('accounting.invoice_reminders');
        self::assertSame(JobResult::OK, $result->status);
        self::assertGreaterThanOrEqual(1, $result->params['%count%']);
        $mails = array_filter(self::getMailerEvents(), static fn ($e) => !$e->isQueued() && str_contains(implode(',', array_map(static fn ($a) => $a->getAddress(), $e->getMessage()->getTo())), "retard-{$uid}@client.ci"));
        self::assertCount(1, $mails);
        $this->request('GET', "/api/accounting/invoices/{$invoice}");
        self::assertSame(1, $this->json()['reminderCount']);

        // Espacées : rien de nouveau tant que 7 jours ne sont pas passés.
        $this->scheduler()->runNow('accounting.invoice_reminders');
        $this->request('GET', "/api/accounting/invoices/{$invoice}");
        self::assertSame(1, $this->json()['reminderCount']);
    }
}
