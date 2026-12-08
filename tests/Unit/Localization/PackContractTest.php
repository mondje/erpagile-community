<?php

declare(strict_types=1);

namespace App\Tests\Unit\Localization;

use App\Core\Localization\Localization;
use App\Modules\HR\Domain\Entity\Employee;
use App\Modules\Payroll\Application\PayrollPack;
use App\Modules\Payroll\Domain\Entity\PayProfile;
use App\Modules\Payroll\Domain\Entity\PayrollPolicy;
use App\Modules\Payroll\Domain\Entity\Payslip;
use App\Modules\Payroll\Domain\Service\PayrollEngine;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;

/**
 * Contrat des packs pays : tout dossier ajouté à localization/ est vérifié
 * ici, sans test à écrire. Une faute de frappe dans un poste, un rôle de
 * compte manquant ou une devise inconnue fait échouer la suite.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PackContractTest extends TestCase
{
    /** Rôles de compte demandés par le code (comptabilisation, paie). */
    private const ROLES = [
        'receivable', 'payable', 'vat_collected', 'vat_deductible', 'income', 'expense', 'bank', 'cash',
        'salaries', 'social_charges', 'employee_advances', 'payroll_payable', 'social_security',
        'retained_earnings', 'retained_losses', 'result_profit', 'result_loss', 'fx_gain', 'fx_loss',
    ];

    private const TYPES = ['asset', 'liability', 'equity', 'income', 'expense'];

    /** @return iterable<string, array{string}> */
    public static function countries(): iterable
    {
        foreach (Localization::countries() as $code) {
            yield $code => [$code];
        }
    }

    /** @dataProvider countries */
    public function testLePaysEstComplet(string $code): void
    {
        $pack = Localization::country($code);
        self::assertIsArray($pack);
        self::assertSame($code, $pack['code'], 'Le code du pack est celui de son dossier');
        self::assertTrue(Countries::exists($code), "{$code} est un code ISO 3166-1");
        self::assertTrue(Currencies::exists($pack['currency']), 'Devise ISO 4217');
        self::assertContains($pack['language'], ['fr', 'en'], 'Langue des données de référence');

        $framework = Localization::framework($pack['framework'] ?? null);
        self::assertIsArray($framework, 'Référentiel comptable existant');

        foreach ($pack['taxes'] ?? [] as $i => $tax) {
            self::assertCount(4, $tax, "Taxe {$i} : [libellé, taux, portée, compte]");
            self::assertContains($tax[2], ['sale', 'purchase', 'both']);
            if (null !== $tax[3]) {
                $account = (string) ($framework['roles'][$tax[3]] ?? $tax[3]);
                self::assertArrayHasKey($account, $framework['chart'], "Compte de la taxe {$i} présent au plan");
            }
        }

        foreach ($pack['legal'] ?? [] as $field => $legal) {
            self::assertContains($field, ['tradeRegister', 'taxId', 'taxRegime']);
            self::assertArrayHasKey('label', $legal);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function frameworks(): iterable
    {
        foreach (glob(Localization::directory().'/_frameworks/*.php') ?: [] as $file) {
            if (!str_ends_with($file, '.statements.php')) {
                yield basename($file, '.php') => [basename($file, '.php')];
            }
        }
    }

    /** @dataProvider frameworks */
    public function testLeReferentielEstCoherent(string $code): void
    {
        $framework = Localization::framework($code);
        self::assertIsArray($framework);

        foreach (self::ROLES as $role) {
            self::assertArrayHasKey($role, $framework['roles'], "Rôle {$role}");
            self::assertArrayHasKey($framework['roles'][$role], $framework['chart'], "Compte du rôle {$role} présent au plan");
        }
        foreach ($framework['chart'] as $account => [$label, $type]) {
            self::assertContains($type, self::TYPES, "Type du compte {$account}");
            self::assertNotEmpty(Localization::text($label, 'fr'));
        }
        foreach ($framework['journals'] as $journal => [, $type, $role]) {
            self::assertContains($type, ['sale', 'purchase', 'bank', 'cash', 'general']);
            self::assertTrue(null === $role || isset($framework['roles'][$role]), "Rôle du journal {$journal}");
        }
        foreach (['closing_journal', 'opening_journal'] as $key) {
            self::assertArrayHasKey($framework['year_end'][$key] ?? '', $framework['journals'], "Journal de clôture {$key}");
        }
    }

    /** @dataProvider frameworks */
    public function testLesEtatsFinanciersSontCoherents(string $code): void
    {
        $file = Localization::directory().'/_frameworks/'.$code.'.statements.php';
        if (!is_file($file)) {
            self::markTestSkipped("Le référentiel {$code} ne décrit pas d'états financiers.");
        }
        $s = require $file;
        $labels = $s['labels'];

        // Compte de résultat : chaque poste affiché est alimenté ou calculé, et libellé.
        $known = array_keys($s['income_statement']['lines']);
        foreach ($s['income_statement']['layout'] as $entry) {
            $ref = is_array($entry) ? $entry[0] : $entry;
            if (is_array($entry)) {
                foreach ($entry[1] as $term) {
                    self::assertContains(ltrim($term, '+-'), $known, "Terme {$term} du solde {$ref} défini avant lui");
                }
                $known[] = $ref;
            } else {
                self::assertArrayHasKey($ref, $s['income_statement']['lines'], "Poste {$ref} alimenté");
            }
            self::assertArrayHasKey($ref, $labels, "Libellé du poste {$ref}");
        }
        foreach ($s['income_statement']['lines'] as $ref => [, $nature]) {
            self::assertContains($nature, ['product', 'charge']);
        }
        self::assertContains($s['income_statement']['result'], $known);

        // Bilan : postes des règles de comptes présents, totaux bien formés.
        $sheet = $s['balance_sheet'];
        $refs = [];
        foreach (['assets', 'liabilities'] as $side) {
            foreach ($sheet[$side] as $entry) {
                if (is_array($entry) && 'heading' === $entry[0]) {
                    continue;
                }
                $ref = is_array($entry) ? $entry[0] : $entry;
                if (is_array($entry)) {
                    foreach ($entry[1] as $part) {
                        self::assertContains($part, $refs, "Composante {$part} du total {$ref} définie avant lui");
                    }
                }
                self::assertArrayHasKey($ref, $labels, "Libellé du poste {$ref}");
                $refs[] = $ref;
            }
        }
        foreach ($sheet['accounts'] as $rule) {
            foreach (array_slice($rule, 1) as $ref) {
                self::assertContains($ref, $refs, "Poste {$ref} des comptes ".implode(',', $rule[0]));
            }
        }
        foreach (['total_assets', 'total_liabilities', 'retained_earnings', 'result'] as $key) {
            self::assertContains($sheet[$key], $refs, $key);
        }
        foreach ($sheet['unclassified'] as $ref) {
            self::assertContains($ref, $refs);
        }
    }

    /** @dataProvider countries */
    public function testLaPaieDuPaysCalculeUnBulletin(string $code): void
    {
        if (!class_exists(PayrollPack::class)) {
            self::markTestSkipped('Payroll module not part of this edition.');
        }
        if (null === PayrollPack::load($code)) {
            self::markTestSkipped("Pas de paie pour {$code}.");
        }

        $policy = new PayrollPolicy();
        PayrollPack::apply($policy, $code);
        self::assertSame(Localization::country($code)['currency'], $policy->getCurrency(), 'Devise de la paie = devise du pays');

        // Comptes cités par les rubriques : au plan du référentiel du pays.
        $chart = Localization::framework(Localization::country($code)['framework'])['chart'];
        foreach ($policy->getRules() as $rule) {
            foreach ([$rule->getDebitAccount(), $rule->getCreditAccount()] as $account) {
                if (null !== $account) {
                    self::assertArrayHasKey($account, $chart, "Compte {$account} de la rubrique {$rule->getCode()}");
                }
            }
        }

        // Un salarié marié, deux enfants, au double du salaire minimum.
        $minimum = (float) ($policy->parameterValues()['SMIG'] ?? $policy->parameterValues()['MINIMUM_WAGE'] ?? 100000);
        $employee = (new Employee())->setFirstName('Test')->setLastName('Pack')->setHireDate(new \DateTime('2020-01-06'));
        $profile = (new PayProfile())->setEmployee($employee)->setBaseSalary(2 * $minimum)
            ->setMaritalStatus(\App\Modules\Payroll\Domain\Enum\MaritalStatus::MARRIED)->setChildrenCount(2);
        $slip = new Payslip();
        (new PayrollEngine())->compute($slip, $profile, $policy, new \DateTime('2026-10-01'), new \DateTime('2026-10-31'));

        self::assertGreaterThan(0, $slip->getNetSalary());
        self::assertLessThan($slip->getGrossSalary(), $slip->getNetSalary(), 'Des retenues sont appliquées');
        self::assertGreaterThan(0, $slip->getEmployerCharges(), 'Des charges patronales sont calculées');
    }
}
