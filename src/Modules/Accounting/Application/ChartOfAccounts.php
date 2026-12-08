<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Core\Localization\Localization;
use App\Entity\Company;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\Journal;
use App\Modules\Accounting\Domain\Entity\Tax;
use App\Modules\Accounting\Domain\Enum\AccountType;
use App\Modules\Accounting\Domain\Enum\JournalType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Plan comptable, journaux et taxes d'une société, tirés de son pack pays.
 *
 * Le référentiel du pays (SYSCOHADA, PCG…) fournit le plan et les journaux,
 * le pays fournit ses taxes. Tout est idempotent : seul ce qui manque est
 * créé, et un compte renommé par le client garde son libellé.
 *
 * Sans dépendance de service, pour l'Installer (instancié avec `new`).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ChartOfAccounts
{
    public static function provision(EntityManagerInterface $em, Company $company): void
    {
        $framework = Localization::frameworkFor($company);
        $language = Localization::language($company);

        $accounts = self::accounts($em, $company);

        foreach ($framework['chart'] ?? [] as $code => [$name, $type, $reconcilable]) {
            $code = (string) $code;
            if (!isset($accounts[$code])) {
                $accounts[$code] = self::create($em, $company, $code, (string) Localization::text($name, $language), AccountType::from($type), (bool) $reconcilable);
            }
        }

        $journals = [];
        foreach ($em->getRepository(Journal::class)->findBy(['company' => $company]) as $journal) {
            $journals[$journal->getCode()] = true;
        }

        foreach ($framework['journals'] ?? [] as $code => [$name, $type, $role]) {
            if (isset($journals[$code])) {
                continue;
            }
            $default = null === $role ? null : ($accounts[Localization::account($company, $role)] ?? null);
            $journal = (new Journal())->setCode((string) $code)->setName((string) Localization::text($name, $language))
                ->setType(JournalType::from($type))->setDefaultAccount($default);
            $journal->setCompany($company);
            $em->persist($journal);
        }

        // Les taxes ne sont proposées qu'à une société qui n'en a aucune :
        // au-delà, le client gère lui-même ses taux.
        if (!$em->getRepository(Tax::class)->findOneBy(['company' => $company])) {
            foreach (Localization::forCompany($company)['taxes'] ?? [] as [$name, $rate, $scope, $role]) {
                $account = null === $role ? null : ($accounts[Localization::account($company, (string) $role)] ?? null);
                $tax = (new Tax())->setName((string) Localization::text($name, $language))->setRate((float) $rate)->setScope((string) $scope)->setAccount($account);
                $tax->setCompany($company);
                $em->persist($tax);
            }
        }
    }

    /**
     * Compte d'un rôle (« payroll_payable ») ou d'un numéro (« 422 ») ; créé
     * s'il manque, avec le libellé du référentiel ou, à défaut, un libellé
     * générique déduit de sa classe.
     */
    public static function ensure(EntityManagerInterface $em, ?Company $company, string $roleOrCode, ?string $fallbackName = null): Account
    {
        $code = Localization::account($company, $roleOrCode);
        $account = $em->getRepository(Account::class)->findOneBy(['company' => $company, 'code' => $code]);
        if ($account) {
            return $account;
        }

        $definition = Localization::frameworkFor($company)['chart'][$code] ?? null;
        if (is_array($definition)) {
            [$name, $type, $reconcilable] = $definition;

            return self::create($em, $company, $code, (string) Localization::text($name, Localization::language($company)), AccountType::from($type), (bool) $reconcilable);
        }

        return self::create($em, $company, $code, $fallbackName ?? $code, self::guessType($code), str_starts_with($code, '4'));
    }

    /** Type d'un compte absent du référentiel, d'après sa classe (plans à classes 1 à 7). */
    public static function guessType(string $code): AccountType
    {
        return match ($code[0] ?? '') {
            '1' => AccountType::EQUITY,
            '2', '3', '5' => AccountType::ASSET,
            '6', '8' => AccountType::EXPENSE,
            '7' => AccountType::INCOME,
            default => AccountType::LIABILITY,
        };
    }

    /** @return array<string, Account> */
    private static function accounts(EntityManagerInterface $em, Company $company): array
    {
        $accounts = [];
        foreach ($em->getRepository(Account::class)->findBy(['company' => $company]) as $account) {
            $accounts[$account->getCode()] = $account;
        }

        return $accounts;
    }

    private static function create(EntityManagerInterface $em, ?Company $company, string $code, string $name, AccountType $type, bool $reconcilable): Account
    {
        $account = (new Account())->setCode($code)->setName(mb_substr($name, 0, 255))->setType($type)->setReconcilable($reconcilable);
        if ($company) {
            $account->setCompany($company);
        }
        $em->persist($account);

        return $account;
    }
}
