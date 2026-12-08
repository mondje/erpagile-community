<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Modules\Payroll\Domain\Entity\Payslip;
use App\Tests\Functional\ApiTestCase;

/**
 * Simulation de bulletin : même calcul que la campagne, sans rien enregistrer ;
 * éléments de la fiche remplacés le temps de la simulation ; rubriques
 * variables saisies ; PDF marqué « Simulation ».
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PayslipSimulationTest extends ApiTestCase
{
    /** @var array<string, string> */
    private array $scope = [];

    private function get(string $uri, int $expected = 200): array
    {
        $this->request('GET', $uri.(str_contains($uri, '?') ? '&' : '?').'companyId='.$this->scope['companyId']);
        $this->assertStatus($expected, $uri);

        return $this->json() ?? [];
    }

    private function post(string $uri, array $payload, int $expected = 201): array
    {
        $this->request('POST', $uri, $this->scope + $payload);
        $this->assertStatus($expected, $uri);

        return $this->json() ?? [];
    }

    private function payslipCount(): int
    {
        return (int) static::getContainer()->get('doctrine')->getManager()->getRepository(Payslip::class)->count([]);
    }

    public function testLaSimulationCalculeCommeLaCampagneSansRienEnregistrer(): void
    {
        $this->requireModules('payroll');

        $uid = bin2hex(random_bytes(3));
        $this->request('POST', '/api/companies/create', ['name' => 'Simulation '.$uid, 'countryCode' => 'CI']);
        $this->assertStatus(201);
        $this->scope = ['companyId' => $this->json()['id']];

        $employee = $this->post('/api/hr/employees/create', ['firstName' => 'Koffi', 'lastName' => 'Sim '.$uid, 'contractType' => 'permanent', 'hireDate' => '2022-03-01']);
        $profile = $this->post('/api/payroll/profiles/create', ['employeeId' => $employee['id'], 'baseSalary' => 400000, 'housingAllowance' => 60000, 'maritalStatus' => 'married', 'childrenCount' => 2]);
        $month = new \DateTimeImmutable('first day of last month');
        $period = $month->format('Y-m');

        $inputs = $this->get('/api/payroll/simulation/inputs');
        self::assertContains('BONUS', array_column($inputs['data'], 'code'));
        self::assertSame('XOF', $inputs['currency']);

        $before = $this->payslipCount();
        $simulated = $this->get("/api/payroll/simulation?profileId={$profile['id']}&period={$period}");
        self::assertSame($before, $this->payslipCount(), 'Aucun bulletin enregistré');
        self::assertSame('Koffi Sim '.$uid, $simulated['employeeName']);
        self::assertSame(460000.0 + $simulated['earnings'][1]['amount'], (float) $simulated['totals']['gross'], 'Base + ancienneté + logement');
        self::assertGreaterThan(0, $simulated['totals']['incomeTax']);

        // Même résultat que le bulletin réel du mois.
        $run = $this->post('/api/payroll/runs/create', ['periodStart' => $month->format('Y-m-d')]);
        $real = $this->get('/api/payroll/payslips?runId='.$run['id'])['data'][0];
        self::assertEqualsWithDelta($real['netSalary'], $simulated['totals']['net'], 0.001);
        self::assertEqualsWithDelta($real['employerCharges'], $simulated['totals']['employer'], 0.001);

        // Augmentation et prime : la fiche n'est pas touchée, la prime s'ajoute au brut.
        $raise = $this->get("/api/payroll/simulation?profileId={$profile['id']}&period={$period}&baseSalary=500000&inputs[BONUS]=75000");
        self::assertContains(75000.0, array_map('floatval', array_column($raise['earnings'], 'amount')));
        self::assertGreaterThan($simulated['totals']['net'], $raise['totals']['net']);
        self::assertSame(400000.0, (float) $this->get("/api/payroll/profiles/{$profile['id']}")['baseSalary'], 'Fiche inchangée');

        // Entrées refusées.
        self::assertArrayHasKey('inputs', $this->get("/api/payroll/simulation?profileId={$profile['id']}&inputs[BASE]=1", 400)['violations'], 'BASE n\'est pas saisissable');
        self::assertArrayHasKey('period', $this->get("/api/payroll/simulation?profileId={$profile['id']}&period=2026-13", 400)['violations']);
        self::assertArrayHasKey('profileId', $this->get('/api/payroll/simulation', 400)['violations']);

        // PDF.
        $this->request('GET', "/api/payroll/simulation?profileId={$profile['id']}&period={$period}&format=pdf&companyId=".$this->scope['companyId']);
        $this->assertStatus(200);
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
    }
}
