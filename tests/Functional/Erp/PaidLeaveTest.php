<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Tests\Functional\ApiTestCase;

/**
 * Congés payés (pack Côte d'Ivoire : 2,2 jours ouvrables par mois, valeur
 * d'un jour sur 26) : acquisition bulletin par bulletin, congé approuvé
 * décompté dans le mois en jours ouvrables, salaire fixe remplacé par
 * l'allocation calculée sur la moyenne des douze derniers mois, compteur,
 * provision comptabilisée avec sa reprise.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PaidLeaveTest extends ApiTestCase
{
    /** @var array<string, string> */
    private array $scope = [];

    private function get(string $uri, int $expected = 200): array
    {
        $this->request('GET', $uri.(str_contains($uri, '?') ? '&' : '?').'companyId='.$this->scope['companyId']);
        $this->assertStatus($expected, $uri);

        return $this->json() ?? [];
    }

    private function post(string $uri, array $payload = [], int $expected = 200): array
    {
        $this->request('POST', $uri, $this->scope + $payload);
        $this->assertStatus($expected, $uri);

        return $this->json() ?? [];
    }

    /** @return array<string, float> montant par code de rubrique */
    private function lines(array $payslip): array
    {
        $out = [];
        foreach ($payslip['lines'] as $line) {
            $out[$line['code']] = (float) $line['amount'];
        }

        return $out;
    }

    private function payRun(string $month): array
    {
        $run = $this->post('/api/payroll/runs/create', ['periodStart' => $month.'-01'], 201);
        $slip = $this->get('/api/payroll/payslips?runId='.$run['id'])['data'][0];

        return [$run, $this->get('/api/payroll/payslips/'.$slip['id'])];
    }

    public function testAcquisitionAllocationCompteurEtProvision(): void
    {
        $this->requireModules('payroll');

        $uid = bin2hex(random_bytes(3));
        $this->request('POST', '/api/companies/create', ['name' => 'Congés '.$uid, 'countryCode' => 'CI']);
        $this->assertStatus(201);
        $this->scope = ['companyId' => $this->json()['id']];

        $employee = $this->post('/api/hr/employees/create', ['firstName' => 'Awa', 'lastName' => 'Congés '.$uid, 'contractType' => 'permanent', 'hireDate' => '2025-01-06'], 201);
        $profile = $this->post('/api/payroll/profiles/create', ['employeeId' => $employee['id'], 'baseSalary' => 300000, 'leaveOpeningBalance' => 5], 201);
        $bonus = array_values(array_filter($this->get('/api/payroll/rules?input=true&limit=50')['data'], static fn ($r) => 'BONUS' === $r['code']))[0]['id'];

        // Mai à juillet : 2,2 jours acquis par mois ; une prime de 78 000 en juin.
        foreach (['2026-05', '2026-06', '2026-07'] as $month) {
            [$run, $slip] = $this->payRun($month);
            self::assertEqualsWithDelta(2.2, $slip['leaveAcquired'], 0.001, "Jours acquis en {$month}");
            self::assertEqualsWithDelta(0, $slip['leaveTaken'], 0.001);
            if ('2026-06' === $month) {
                $this->post("/api/payroll/payslips/{$slip['id']}/lines", ['ruleId' => $bonus, 'label' => 'Prime de juin', 'amount' => 78000], 201);
            }
            $this->post("/api/payroll/runs/{$run['id']}/validate");
        }

        // Congé du lundi 10 au lundi 17 août : 6 jours ouvrés côté RH, 7 jours ouvrables en paie.
        $types = $this->get('/api/hr/leave-types')['data'];
        $cp = array_values(array_filter($types, static fn ($t) => 'CP' === $t['code']))[0]['id'];
        $leave = $this->post('/api/hr/leaves/create', ['employeeId' => $employee['id'], 'leaveTypeId' => $cp, 'startDate' => '2026-08-10', 'endDate' => '2026-08-17'], 201);
        $this->post("/api/hr/leaves/{$leave['id']}/submit");
        $this->post("/api/hr/leaves/{$leave['id']}/approve");

        [$august, $slip] = $this->payRun('2026-08');
        $lines = $this->lines($slip);
        self::assertEqualsWithDelta(7, $slip['leaveTaken'], 0.001, 'Jours ouvrables du lundi au lundi');
        // Salaire fixe des 7 jours retiré : 300 000 × 7 / 26.
        self::assertSame(-80769.0, $lines['LEAVE_ABSENCE']);
        // Allocation : moyenne de mai-juillet (300 000, 378 000, 300 000 → 326 000) × 7 / 26.
        self::assertSame(87769.0, $lines['LEAVE_PAY']);
        self::assertSame(307000.0, (float) $slip['grossSalary']);
        $this->post("/api/payroll/runs/{$august['id']}/validate");

        // Compteur : 5 de reprise + 4 × 2,2 acquis − 7 pris = 6,8.
        $counter = $this->get("/api/payroll/profiles/{$profile['id']}/leave");
        self::assertEqualsWithDelta(6.8, $counter['balance'], 0.001);
        self::assertSame('opening', end($counter['data'])['status'], 'Reprise en dernier (plus récent d\'abord)');
        self::assertEqualsWithDelta(7, $counter['data'][0]['taken'], 0.001);

        // Provision au 31 août : 6,8 j × (moyenne mai-août 321 250 ÷ 26 = 12 355,77) = 84 019.
        $report = $this->get('/api/payroll/reports/leave-provision?to=2026-08-31');
        $rows = $report['sections'][0]['rows'];
        self::assertEqualsWithDelta(6.8, $rows[0]['cells']['balance'], 0.001);
        self::assertEqualsWithDelta(12355.77, $rows[0]['cells']['dailyValue'], 0.01);
        self::assertEqualsWithDelta(84019, end($rows)['cells']['amount'], 0.5);

        $this->post('/api/payroll/reports/leave-provision/post', ['to' => '2026-08-31']);
        $this->post('/api/payroll/reports/leave-provision/post', ['to' => '2026-08-31'], 422);
        $balance = [];
        foreach ($this->get('/api/accounting/balance?from=2026-08-31&to=2026-08-31&limit=500')['data'] as $row) {
            $balance[$row['code']] = (float) $row['debit'] - (float) $row['credit'];
        }
        self::assertEqualsWithDelta(87769 + 84019, $balance['6613'] ?? 0, 0.5, 'Allocation d\'août (paie du 31) et provision au 31 août');
        self::assertEqualsWithDelta(-84019, $balance['4281'] ?? 0, 0.5, 'Dette provisionnée');
        $after = [];
        foreach ($this->get('/api/accounting/balance?from=2026-08-31&to=2026-09-01&limit=500')['data'] as $row) {
            $after[$row['code']] = (float) $row['debit'] - (float) $row['credit'];
        }
        self::assertEqualsWithDelta(0, $after['4281'] ?? 0, 0.5, 'Reprise le lendemain');

        // Simulation : jours de congé saisis.
        $simulated = $this->get("/api/payroll/simulation?profileId={$profile['id']}&period=2026-09&leaveDays=3");
        self::assertEqualsWithDelta(3, $simulated['leaveTaken'], 0.001);
        self::assertContains('LEAVE_PAY', array_column($simulated['earnings'], 'code'));
    }

    public function testDecompteDesJoursSelonLUniteDuPays(): void
    {
        $this->requireModules('payroll');

        $from = new \DateTimeImmutable('2026-08-10');
        $to = new \DateTimeImmutable('2026-08-17');
        self::assertSame(6.0, \App\Modules\Payroll\Application\PaidLeave::countDays($from, $to, 5), 'Ouvrés');
        self::assertSame(7.0, \App\Modules\Payroll\Application\PaidLeave::countDays($from, $to, 6), 'Ouvrables');
        self::assertSame(8.0, \App\Modules\Payroll\Application\PaidLeave::countDays($from, $to, 7), 'Calendaires');
        self::assertSame(0.5, \App\Modules\Payroll\Application\PaidLeave::countDays($from, $from, 6, true), 'Demi-journée');
    }
}
