<?php

declare(strict_types=1);

namespace App\Modules\Pos\Application;

use App\Entity\Module;
use App\Modules\Accounting\Application\ChartOfAccounts;
use App\Modules\Accounting\Domain\Entity\JournalEntryLine;
use App\Modules\Accounting\Domain\Enum\JournalType;
use App\Modules\Accounting\Service\Poster;
use App\Modules\Pos\Domain\Entity\CashSession;
use App\Modules\Pos\Domain\Enum\MovementType;
use App\Modules\Pos\Domain\Enum\SessionStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Comptabilisation d'une session fermée (ventes du jour), dans le journal de
 * caisse : trésorerie au débit par mode d'encaissement (espèces en caisse, le
 * reste en banque), ventes hors taxes et TVA collectée au crédit, écart de
 * caisse en charge ou en produit, apports, retraits et dépenses.
 *
 * Aucun numéro de compte ici : les rôles (`cash`, `bank`, `income`,
 * `vat_collected`, `cash_shortage`, `cash_overage`, `cash_transfer`,
 * `expense`) sont résolus dans le référentiel comptable de la société.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SessionPosting
{
    public function __construct(
        private readonly Poster $poster,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function accountingInstalled(EntityManagerInterface $em): bool
    {
        return (bool) $em->getRepository(Module::class)->findOneBy(['code' => 'accounting'])?->isInstalled();
    }

    public function post(EntityManagerInterface $em, CashSession $session): ?string
    {
        if (SessionStatus::CLOSED !== $session->getStatus()) {
            return SessionStatus::POSTED === $session->getStatus() ? 'pos.session.already_posted' : 'pos.session.not_closed';
        }
        if (!self::accountingInstalled($em)) {
            return 'pos.session.no_accounting';
        }

        $company = $session->getCompany();
        $journal = $this->poster->journal($em, $company, JournalType::CASH);
        if (null === $journal) {
            return 'pos.session.no_cash_journal';
        }

        // Débits et crédits par rôle de compte, puis une ligne par compte.
        $debit = [];
        $credit = [];
        $add = static function (array &$side, string $role, float $amount): void {
            if (abs($amount) >= CashDesk::EPSILON) {
                $side[$role] = round(($side[$role] ?? 0.0) + $amount, 2);
            }
        };

        foreach ($session->getPayments() as $payment) {
            $signed = $payment->getSignedAmount();
            $tax = $payment->isRefund() ? -$payment->getTaxAmount() : $payment->getTaxAmount();
            $add($debit, $payment->getMethod()->isCash() ? 'cash' : 'bank', $signed);
            $add($credit, $payment->getIncomeRole() ?: 'income', $signed - $tax);
            $add($credit, 'vat_collected', $tax);
        }
        foreach ($session->getMovements() as $movement) {
            $amount = $movement->getAmount();
            match ($movement->getType()) {
                MovementType::DEPOSIT => [$add($debit, 'cash', $amount), $add($credit, 'cash_transfer', $amount)],
                MovementType::WITHDRAWAL => [$add($debit, 'cash_transfer', $amount), $add($credit, 'cash', $amount)],
                MovementType::EXPENSE => [$add($debit, 'expense', $amount), $add($credit, 'cash', $amount)],
            };
        }
        $gap = (float) $session->getDifference();
        if ($gap <= -CashDesk::EPSILON) {
            $add($debit, 'cash_shortage', -$gap);
            $add($credit, 'cash', -$gap);
        } elseif ($gap >= CashDesk::EPSILON) {
            $add($debit, 'cash', $gap);
            $add($credit, 'cash_overage', $gap);
        }

        // Un même rôle au débit et au crédit (espèces) : on ne garde que le solde.
        foreach (array_intersect_key($debit, $credit) as $role => $amount) {
            $net = round($amount - $credit[$role], 2);
            unset($debit[$role], $credit[$role]);
            $net > 0 ? $add($debit, $role, $net) : $add($credit, $role, -$net);
        }
        // Montant négatif (remboursements supérieurs aux ventes) : changement de côté.
        foreach ($debit as $role => $amount) {
            if ($amount < 0) {
                unset($debit[$role]);
                $add($credit, $role, -$amount);
            }
        }
        foreach ($credit as $role => $amount) {
            if ($amount < 0) {
                unset($credit[$role]);
                $add($debit, $role, -$amount);
            }
        }

        $label = $this->translator->trans('pos.entry.label', ['%register%' => (string) $session->getRegisterName(), '%number%' => $session->getNumber()], 'validators');
        if ([] === $debit && [] === $credit) {
            // Session sans aucune opération : rien à écrire, mais elle est soldée.
            $session->setStatus(SessionStatus::POSTED);

            return null;
        }

        $entry = $this->poster->newEntry($em, $company, $journal, $session->getClosedAt() ?? new \DateTime('today'), $label, $session->getNumber());
        foreach ([true => $debit, false => $credit] as $isDebit => $amounts) {
            foreach ($amounts as $role => $amount) {
                $account = 'cash' === $role && $journal->getDefaultAccount() ? $journal->getDefaultAccount() : ChartOfAccounts::ensure($em, $company, $role);
                $entry->addLine((new JournalEntryLine())
                    ->setAccount($account)
                    ->setLabel(mb_substr($label, 0, 255))
                    ->setDebit($isDebit ? round($amount, 2) : 0.0)
                    ->setCredit($isDebit ? 0.0 : round($amount, 2)));
            }
        }

        if ($error = $this->poster->postEntry($entry)) {
            return $error;
        }
        $em->persist($entry);
        $session->setJournalReference($entry->getReference())->setStatus(SessionStatus::POSTED);

        return null;
    }
}
