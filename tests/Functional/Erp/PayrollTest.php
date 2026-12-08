<?php

declare(strict_types=1);

namespace App\Tests\Functional\Erp;

use App\Tests\Functional\ApiTestCase;

/**
 * Paie de bout en bout : fiche de paie → campagne → rubriques variables →
 * validation (écriture équilibrée) → paiement → bulletin PDF → état des cotisations.
 *
 * Chaque test prend un mois à lui (année future) pour ne pas rencontrer la
 * campagne d'un autre test dans la base partagée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PayrollTest extends ApiTestCase
{
    private function uid(): string
    {
        return substr(bin2hex(random_bytes(4)), 0, 8);
    }

    private function call(string $method, string $uri, array $payload = [], int $expected = 200): array
    {
        $this->request($method, $uri, $payload);
        $this->assertStatus($expected, "{$method} {$uri}");

        return $this->json() ?? [];
    }

    /** Mois libre : chaque exécution prend un mois différent d'une année lointaine. */
    private function freeMonth(): string
    {
        return sprintf('%d-%02d-10', random_int(2101, 2900), random_int(1, 12));
    }

    private function employeeWithProfile(array $profile, string $hire = '2023-09-04'): string
    {
        $employee = $this->call('POST', '/api/hr/employees/create', ['firstName' => 'Paie', 'lastName' => $this->uid(), 'contractType' => 'permanent', 'hireDate' => $hire], 201);
        $this->call('POST', '/api/payroll/profiles/create', ['employeeId' => $employee['id']] + $profile, 201);

        return $employee['id'];
    }

    public function testUneCampagneSeCalculeSeComptabiliseEtSePaie(): void
    {
        $this->requireModules('payroll');

        $month = $this->freeMonth();
        $employee = $this->employeeWithProfile(['baseSalary' => 500000, 'housingAllowance' => 100000, 'transportAllowance' => 50000, 'maritalStatus' => 'married', 'childrenCount' => 2], '2000-01-01');

        $this->request('POST', '/api/payroll/profiles/create', ['employeeId' => $employee, 'baseSalary' => 1]);
        $this->assertStatus(400, 'Une seule fiche de paie par salarié');

        $run = $this->call('POST', '/api/payroll/runs/create', ['periodStart' => $month], 201);
        self::assertMatchesRegularExpression('/^PAIE-\d{4}-\d{4}$/', (string) $run['reference']);
        self::assertSame(substr($month, 0, 8).'01', substr((string) $run['periodStart'], 0, 10), 'Période ramenée au mois');
        self::assertGreaterThanOrEqual(1, $run['payslipCount']);

        $this->request('POST', '/api/payroll/runs/create', ['periodStart' => $month]);
        $this->assertStatus(400, 'Une seule campagne active par mois');

        $slips = $this->call('GET', "/api/payroll/payslips?runId={$run['id']}&limit=500")['data'];
        $slip = array_values(array_filter($slips, static fn ($s) => ($s['employee']['id'] ?? null) === $employee))[0] ?? null;
        self::assertNotNull($slip, 'Bulletin généré pour le salarié');

        // Embauché en 2000 : ancienneté plafonnée à 25 %.
        $years = (int) substr($month, 0, 4) - 2000;
        self::assertSame($years, $slip['seniorityYears']);
        self::assertEqualsWithDelta(25, $slip['seniorityRate'], 0.001);
        self::assertEqualsWithDelta(500000 * 1.25 + 150000, $slip['grossSalary'], 0.01);

        // Prime variable (rubrique de saisie BONUS du régime) → recalcul du bulletin.
        $inputs = $this->call('GET', '/api/payroll/rules?input=true&limit=100')['data'];
        $bonus = array_values(array_filter($inputs, static fn ($r) => 'BONUS' === $r['code']))[0]['id'];
        $this->call('POST', "/api/payroll/payslips/{$slip['id']}/lines", ['ruleId' => $bonus, 'label' => 'Prime de fin d\'année', 'amount' => 100000], 201);
        $after = $this->call('GET', "/api/payroll/payslips/{$slip['id']}");
        self::assertEqualsWithDelta($slip['grossSalary'] + 100000, $after['grossSalary'], 0.01, 'Prime ajoutée au brut');
        self::assertGreaterThan($slip['incomeTax'], $after['incomeTax'], 'Impôt recalculé');
        self::assertEqualsWithDelta($after['grossSalary'] - $after['socialEmployee'] - $after['incomeTax'] - $after['otherDeductions'], $after['netSalary'], 0.01);

        $this->request('PATCH', "/api/payroll/payslips/{$slip['id']}", ['netSalary' => 1]);
        $this->assertStatus(400, 'Un bulletin ne se modifie pas directement');

        // Validation : écriture de paie équilibrée au journal SAL.
        $validated = $this->call('POST', "/api/payroll/runs/{$run['id']}/validate");
        self::assertSame('validated', $validated['status']);
        self::assertMatchesRegularExpression('/^SAL-/', (string) $validated['entryReference']);

        $entries = $this->call('GET', '/api/accounting/entries?limit=200&q='.urlencode((string) $validated['entryReference']))['data'];
        $entry = array_values(array_filter($entries, static fn ($e) => $e['reference'] === $validated['entryReference']))[0];
        self::assertSame('posted', $entry['status']);
        self::assertEqualsWithDelta($entry['totalDebit'], $entry['totalCredit'], 0.01, 'Écriture équilibrée');
        self::assertEqualsWithDelta($validated['totalGross'] + $validated['totalEmployerCharges'], $entry['totalDebit'], 0.01, 'Débit = brut + charges patronales');

        $this->request('POST', "/api/payroll/payslips/{$slip['id']}/lines", ['ruleId' => $bonus, 'label' => 'Tardive', 'amount' => 1]);
        $this->assertStatus(422, 'Bulletin figé après validation');
        $this->request('POST', "/api/payroll/runs/{$run['id']}/cancel");
        $this->assertStatus(422, 'Une campagne validée ne s\'annule pas');

        // Paiement par la banque.
        $paid = $this->call('POST', "/api/payroll/runs/{$run['id']}/pay");
        self::assertSame('paid', $paid['status']);
        self::assertMatchesRegularExpression('/^BNQ-/', (string) $paid['paymentReference']);

        // Bulletin PDF.
        $this->request('GET', "/api/payroll/payslips/{$slip['id']}/pdf");
        $this->assertStatus(200, 'Bulletin PDF');
        self::assertSame('application/pdf', $this->client->getResponse()->headers->get('Content-Type'));
        self::assertStringStartsWith('%PDF-', (string) $this->client->getResponse()->getContent());

        // État des cotisations du mois = bulletins de la campagne.
        $first = substr($month, 0, 8).'01';
        $last = (new \DateTimeImmutable($first))->modify('last day of this month')->format('Y-m-d');
        $report = $this->call('GET', "/api/payroll/reports/contributions?from={$first}&to={$last}");
        $cnpsTotal = end($report['sections'][0]['rows'])['cells']['total'];
        $expected = 0.0;
        foreach ($this->call('GET', "/api/payroll/payslips?runId={$run['id']}&limit=500")['data'] as $s) {
            $expected += $s['socialEmployee'];
        }
        self::assertGreaterThan($expected, $cnpsTotal, 'CNPS totale = parts salariales + patronales');
        foreach ($report['checks'] as $check) {
            self::assertTrue($check['ok'], $check['label']);
        }
    }

    public function testUneCampagneVideNeSeValidePasEtUneAnnuleeSeReprend(): void
    {
        $this->requireModules('payroll');

        $month = $this->freeMonth();
        $run = $this->call('POST', '/api/payroll/runs/create', ['periodStart' => $month], 201);

        $this->call('POST', "/api/payroll/runs/{$run['id']}/cancel");
        $this->request('POST', "/api/payroll/runs/{$run['id']}/validate");
        $this->assertStatus(422, 'Une campagne annulée ne se valide pas');

        $replacement = $this->call('POST', '/api/payroll/runs/create', ['periodStart' => $month], 201);
        $this->request('POST', "/api/payroll/runs/{$run['id']}/reset");
        $this->assertStatus(422, 'Pas de remise en brouillon si le mois a déjà une campagne');

        $this->call('POST', "/api/payroll/runs/{$replacement['id']}/cancel");
        self::assertSame('draft', $this->call('POST', "/api/payroll/runs/{$run['id']}/reset")['status'], 'Reprise possible une fois le mois libéré');
    }

    public function testLeRegimeEstRempliParLePackEtSesRubriquesSontControlees(): void
    {
        $this->requireModules('payroll');

        $settings = $this->call('GET', '/api/payroll/settings')['data'];
        self::assertNotEmpty($settings, 'Régime créé à l\'installation');
        $policy = $settings[0];
        self::assertSame('CI', $policy['country']);
        self::assertGreaterThan(15, $policy['rulesCount']);
        $codes = array_column($policy['parameters'], 'value', 'code');
        self::assertEqualsWithDelta(75000, $codes['SMIG'], 0.01);
        self::assertEqualsWithDelta(6.3, $codes['PENSION_EMPLOYEE_RATE'], 0.001);

        $this->request('PATCH', "/api/payroll/settings/{$policy['id']}", ['parameters' => [['code' => 'bad code', 'label' => 'x', 'value' => 1]]]);
        $this->assertStatus(400, 'Code de paramètre invalide refusé');

        $packs = $this->call('GET', '/api/payroll/settings/packs');
        self::assertContains('CI', array_column($packs, 'value'));
        $this->call('POST', "/api/payroll/settings/{$policy['id']}/apply-pack");

        // Rubrique propre au client, contrôlée à l'enregistrement.
        $uid = strtoupper($this->uid());
        $this->request('POST', '/api/payroll/rules/create', ['code' => 'PANIER_'.$uid, 'name' => 'Prime de panier', 'kind' => 'earning', 'method' => 'fixed', 'sequence' => 35, 'amount' => 'BASE_SALARY * 0.0 + 1OOO']);
        $this->assertStatus(400, 'Expression invalide refusée');
        self::assertArrayHasKey('amount', $this->json()['violations'] ?? []);

        $this->request('POST', '/api/payroll/rules/create', ['code' => 'GROSS', 'name' => 'x', 'kind' => 'earning', 'method' => 'fixed', 'amount' => '1']);
        $this->assertStatus(400, 'Code réservé refusé');

        $this->request('POST', '/api/payroll/rules/create', ['code' => 'AVANT_'.$uid, 'name' => 'x', 'kind' => 'earning', 'method' => 'formula', 'sequence' => 5, 'amount' => 'ITS * 2']);
        $this->assertStatus(400, 'Une rubrique ne lit pas une rubrique calculée après elle');

        $rule = $this->call('POST', '/api/payroll/rules/create', ['code' => 'PANIER_'.$uid, 'name' => 'Prime de panier', 'kind' => 'earning', 'method' => 'fixed', 'sequence' => 35, 'amount' => 'round(1000 * PRESENCE)', 'debitAccount' => '661'], 201);
        self::assertSame('PANIER_'.$uid, $rule['code']);
        $this->call('PATCH', "/api/payroll/rules/{$rule['id']}", ['active' => false]);

        $this->call('GET', '/api/payroll/dashboard');
        $this->call('GET', '/api/modules/payroll/views/report?resource=contributions');
        $this->call('GET', '/api/modules/payroll/views/list?resource=rules');
    }
}
