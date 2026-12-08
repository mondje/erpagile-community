<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Modules\Payroll\Application\ExitSettlement;
use App\Tests\Functional\ApiTestCase;

/**
 * Solde de tout compte (pack Côte d'Ivoire) : au mois de sortie, indemnité
 * de licenciement sur le salaire moyen des 12 derniers mois et l'ancienneté
 * (30 % par année jusqu'à 5 ans, 35 % ensuite), préavis payé, congés restant
 * dus payés et retirés du compteur. Démission et faute lourde : pas
 * d'indemnité de licenciement.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ExitSettlementTest extends ApiTestCase
{
    /** @var array<string, string> */
    private array $scope = [];

    private function get(string $uri, int $expected = 200): array
    {
        $this->request('GET', $uri.(str_contains($uri, '?') ? '&' : '?').'companyId='.$this->scope['companyId']);
        $this->assertStatus($expected, $uri);

        return $this->json() ?? [];
    }

    private function send(string $method, string $uri, array $payload = [], int $expected = 200): array
    {
        $this->request($method, $uri, $this->scope + $payload);
        $this->assertStatus($expected, "{$method} {$uri}");

        return $this->json() ?? [];
    }

    /** @return array<string, float> */
    private static function lines(array $lines): array
    {
        $out = [];
        foreach ($lines as $line) {
            $out[$line['code']] = (float) $line['amount'];
        }

        return $out;
    }

    public function testSoldeDeToutCompteDUnLicenciement(): void
    {
        $this->requireModules('payroll');

        $uid = bin2hex(random_bytes(3));
        $this->request('POST', '/api/companies/create', ['name' => 'Départ '.$uid, 'countryCode' => 'CI']);
        $this->assertStatus(201);
        $this->scope = ['companyId' => $this->json()['id']];

        $employee = $this->send('POST', '/api/hr/employees/create', ['firstName' => 'Yao', 'lastName' => 'Départ '.$uid, 'contractType' => 'permanent', 'hireDate' => '2019-03-01'], 201);
        $profile = $this->send('POST', '/api/payroll/profiles/create', ['employeeId' => $employee['id'], 'baseSalary' => 400000, 'housingAllowance' => 50000, 'leaveOpeningBalance' => 10], 201);

        // Juin à août : 400 000 + ancienneté 7 % (28 000) + logement 50 000 = 478 000 de brut.
        foreach (['2026-06', '2026-07', '2026-08'] as $month) {
            $run = $this->send('POST', '/api/payroll/runs/create', ['periodStart' => $month.'-01'], 201);
            self::assertSame(478000.0, (float) $this->get('/api/payroll/payslips?runId='.$run['id'])['data'][0]['grossSalary']);
            $this->send('POST', "/api/payroll/runs/{$run['id']}/validate");
        }

        // Licenciement au 30 septembre, un mois de préavis payé.
        $this->send('PATCH', "/api/hr/employees/{$employee['id']}", ['endDate' => '2026-09-30']);
        $this->send('PATCH', "/api/payroll/profiles/{$profile['id']}", ['exitReason' => 'dismissal', 'exitNoticeMonths' => 1]);

        // Simulation et bulletin réel donnent le même solde.
        $simulated = $this->get("/api/payroll/simulation?profileId={$profile['id']}&period=2026-09");
        $run = $this->send('POST', '/api/payroll/runs/create', ['periodStart' => '2026-09-01'], 201);
        $slipId = $this->get('/api/payroll/payslips?runId='.$run['id'])['data'][0]['id'];
        $slip = $this->get('/api/payroll/payslips/'.$slipId);
        $lines = self::lines($slip['lines']);

        $seniority = ExitSettlement::seniority(new \DateTimeImmutable('2019-03-01'), new \DateTimeImmutable('2026-09-30'));
        self::assertEqualsWithDelta(7.586, $seniority, 0.001, '7 ans et 214 jours sur 365');
        $severance = round(478000 * (30 * 5 + 35 * ($seniority - 5)) / 100);
        self::assertEqualsWithDelta($severance, $lines['SEVERANCE'], 1.0, 'Moyenne 478 000 × (5 × 30 % + 2,59 × 35 %)');
        self::assertSame(450000.0, $lines['EXIT_NOTICE_PAY'], 'Un mois de salaire fixe (base + logement)');
        // Congés dus : 10 de reprise + 4 × 2,2 = 18,8 jours × 478 000 / 26.
        self::assertSame(round(478000 * 18.8 / 26), $lines['LEAVE_SETTLEMENT_PAY']);
        self::assertEqualsWithDelta($lines['SEVERANCE'] + (float) $slip['taxableGross'], (float) $slip['grossSalary'], 0.5, 'Indemnité de licenciement hors base imposable');
        self::assertEqualsWithDelta($simulated['totals']['net'], (float) $slip['netSalary'], 0.5, 'Simulation = bulletin réel');

        $this->send('POST', "/api/payroll/runs/{$run['id']}/validate");
        self::assertEqualsWithDelta(0, $this->get("/api/payroll/profiles/{$profile['id']}/leave")['balance'], 0.001, 'Compteur soldé');

        // Démission ou faute lourde : préavis et congés, pas d'indemnité de licenciement.
        foreach (['resignation', 'gross_misconduct'] as $reason) {
            $other = self::lines($this->get("/api/payroll/simulation?profileId={$profile['id']}&period=2026-09&exitReason={$reason}")['earnings']);
            self::assertArrayNotHasKey('SEVERANCE', $other, $reason);
        }
        // Hors du mois de sortie : rien.
        $october = self::lines($this->get("/api/payroll/simulation?profileId={$profile['id']}&period=2026-08")['earnings']);
        self::assertArrayNotHasKey('EXIT_NOTICE_PAY', $october);
    }
}
