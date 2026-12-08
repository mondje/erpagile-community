<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Tests\Functional\ApiTestCase;

/**
 * Exports de la paie : fichier de virements des salaires (salariés sans
 * compte et autres modes de paiement signalés) et déclarations (état par
 * organisme, détail nominatif) en CSV.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PayrollExportTest extends ApiTestCase
{
    /** @var array<string, string> */
    private array $scope = [];

    private function call(string $method, string $uri, array $payload = [], int $expected = 200): array
    {
        $uri .= 'GET' === $method ? (str_contains($uri, '?') ? '&' : '?').'companyId='.$this->scope['companyId'] : '';
        $this->request($method, $uri, 'GET' === $method ? null : $this->scope + $payload);
        $this->assertStatus($expected, "{$method} {$uri}");

        return $this->json() ?? [];
    }

    private function csv(string $uri): array
    {
        $this->request('GET', $uri.(str_contains($uri, '?') ? '&' : '?').'format=csv&companyId='.$this->scope['companyId']);
        $this->assertStatus(200, $uri);
        $response = $this->client->getResponse();
        self::assertStringStartsWith('text/csv', (string) $response->headers->get('Content-Type'));
        self::assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $body = (string) $response->getContent();
        self::assertStringStartsWith("\u{FEFF}", $body, 'BOM UTF-8 pour Excel');

        return array_map(static fn (string $l) => str_getcsv($l, ';', '"', ''), array_values(array_filter(explode("\r\n", substr($body, 3)))));
    }

    public function testVirementsEtDeclarationsDUneCampagneValidee(): void
    {
        $this->requireModules('payroll');

        $uid = bin2hex(random_bytes(3));
        $company = $this->call2('POST', '/api/companies/create', ['name' => 'Paie export '.$uid, 'countryCode' => 'CI']);
        $this->scope = ['companyId' => $company['id']];

        $staff = [
            ['Awa', 'bank_transfer', 'CI008 01111 012345678901 23', 450000],
            ['Yao', 'bank_transfer', null, 300000],
            ['Ama', 'mobile_money', null, 250000],
        ];
        foreach ($staff as [$first, $method, $account, $salary]) {
            $employee = $this->call('POST', '/api/hr/employees/create', ['firstName' => $first, 'lastName' => 'Test '.$uid, 'contractType' => 'permanent', 'hireDate' => '2024-01-08'], 201);
            $this->call('POST', '/api/payroll/profiles/create', ['employeeId' => $employee['id'], 'baseSalary' => $salary, 'payMethod' => $method, 'bankAccount' => $account, 'socialSecurityNumber' => 'SS-'.$first], 201);
        }

        $month = (new \DateTimeImmutable('first day of last month'))->format('Y-m-d');
        $run = $this->call('POST', '/api/payroll/runs/create', ['periodStart' => $month], 201);
        $this->call('GET', "/api/payroll/runs/{$run['id']}/transfers", [], 422);
        $this->call('POST', "/api/payroll/runs/{$run['id']}/validate");

        $transfers = $this->call('GET', "/api/payroll/runs/{$run['id']}/transfers");
        self::assertSame(1, $transfers['count'], 'Seule Awa a un compte et est payée par virement');
        self::assertSame(['Awa Test '.$uid], array_column($transfers['lines'], 'name'));
        self::assertSame(['Yao Test '.$uid], $transfers['missingAccounts']);
        self::assertSame(['mobile_money' => 1], $transfers['otherMethods']);

        $file = $this->csv("/api/payroll/runs/{$run['id']}/transfers");
        self::assertCount(2, $file, 'En-tête + une ligne');
        self::assertMatchesRegularExpression('/^EMP-\d+$/', $file[1][0], 'Matricule');
        self::assertSame(['Awa Test '.$uid, 'CI008 01111 012345678901 23'], array_slice($file[1], 1, 2));
        self::assertEqualsWithDelta($transfers['lines'][0]['amount'], (float) $file[1][3], 0.01);

        $from = substr($month, 0, 8).'01';
        $to = (new \DateTimeImmutable($from))->modify('last day of this month')->format('Y-m-d');
        $branches = $this->csv("/api/payroll/reports/contributions?from={$from}&to={$to}");
        self::assertGreaterThan(1, count($branches), 'Au moins une branche de cotisation');

        $nominative = $this->csv("/api/payroll/reports/contributions/employees?from={$from}&to={$to}");
        self::assertCount(4, $nominative, 'En-tête + trois salariés');
        self::assertSame(['Ama Test '.$uid, 'SS-Ama'], array_slice($nominative[1], 1, 2), 'Trié par nom');
        $json = $this->call('GET', "/api/payroll/reports/contributions/employees?from={$from}&to={$to}");
        self::assertNotEmpty($json['organizations']);
        self::assertCount(3, $json['employees']);
    }

    private function call2(string $method, string $uri, array $payload): array
    {
        $this->request($method, $uri, $payload);
        $this->assertStatus(201);

        return $this->json();
    }
}
