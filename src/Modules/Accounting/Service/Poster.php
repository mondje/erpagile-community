<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Service;

use App\Core\Crud\Sequence;
use App\Core\Localization\Localization;
use App\Entity\Company;
use App\Modules\Accounting\Application\ChartOfAccounts;
use App\Modules\Accounting\Application\ExchangeRates;
use App\Modules\Accounting\Application\FiscalYears;
use App\Modules\Accounting\Application\Reconciler;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\Invoice;
use App\Modules\Accounting\Domain\Entity\InvoiceLine;
use App\Modules\Accounting\Domain\Entity\Journal;
use App\Modules\Accounting\Domain\Entity\JournalEntry;
use App\Modules\Accounting\Domain\Entity\JournalEntryLine;
use App\Modules\Accounting\Domain\Entity\Payment;
use App\Modules\Accounting\Domain\Enum\EntryStatus;
use App\Modules\Accounting\Domain\Enum\InvoiceStatus;
use App\Modules\Accounting\Domain\Enum\InvoiceType;
use App\Modules\Accounting\Domain\Enum\JournalType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Comptabilisation des factures et des règlements (partie double, plan du pays de la société).
 *
 *  Facture client     411 Clients (D)          / 70x Ventes (C) + 4431 TVA collectée (C)
 *  Facture fournisseur 60x Achats (D) + 4452 TVA déductible (D) / 401 Fournisseurs (C)
 *  Avoirs : sens inverse.
 *  Encaissement       52x/57x Trésorerie (D)   / 411 Clients (C)
 *  Décaissement       401 Fournisseurs (D)      / 52x/57x Trésorerie (C)
 *
 * Les numéros ci-dessus sont ceux du SYSCOHADA : le code demande un rôle
 * (clients, TVA collectée…) et le référentiel du pays de la société donne le
 * numéro. Les comptes sont cherchés dans le plan de la société ; un plan
 * incomplet refuse la comptabilisation plutôt que d'écrire sur un compte au hasard.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class Poster
{
    /** Rôles de compte, résolus en numéros par le référentiel du pays de la société. */
    public const RECEIVABLE = 'receivable';
    public const PAYABLE = 'payable';
    public const VAT_COLLECTED = 'vat_collected';
    public const VAT_DEDUCTIBLE = 'vat_deductible';
    public const DEFAULT_INCOME = 'income';
    public const DEFAULT_EXPENSE = 'expense';
    public const FX_GAIN = 'fx_gain';
    public const FX_LOSS = 'fx_loss';

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** Comptabilise une facture brouillon. Retourne une clé d'erreur, ou null. */
    public function postInvoice(Invoice $invoice, EntityManagerInterface $em): ?string
    {
        if (InvoiceStatus::DRAFT !== $invoice->getStatus()) {
            return 'accounting.invoice.invalid_transition';
        }

        if ($invoice->getLines()->isEmpty() || $invoice->getTotal() <= 0) {
            return 'accounting.invoice.empty';
        }

        $company = $invoice->getCompany();
        $supplierSide = $invoice->isSupplierSide();
        $journal = $invoice->getJournal() ?? $this->journal($em, $company, $supplierSide ? JournalType::PURCHASE : JournalType::SALE);

        if (!$journal) {
            return 'accounting.journal_missing';
        }

        $partnerAccount = $this->account($em, $company, $supplierSide ? self::PAYABLE : self::RECEIVABLE);
        $taxAccount = $this->account($em, $company, $supplierSide ? self::VAT_DEDUCTIBLE : self::VAT_COLLECTED);
        $defaultLineAccount = $journal->getDefaultAccount() ?? $this->account($em, $company, $supplierSide ? self::DEFAULT_EXPENSE : self::DEFAULT_INCOME);

        if (!$partnerAccount || !$defaultLineAccount || ($invoice->getTaxAmount() > 0 && !$taxAccount)) {
            return 'accounting.account_missing';
        }

        $invoice->recomputeTotals();

        // Facture en devise étrangère : écriture en devise de la société, au
        // cours du jour de la facture. Le compte du tiers reçoit la somme des
        // montants convertis, pour que l'écriture tombe juste malgré les arrondis.
        $rate = ExchangeRates::rate($em, $company, $invoice->getCurrency(), $invoice->getInvoiceDate() ?? new \DateTime('today'));
        if (null === $rate) {
            return ExchangeRates::MISSING;
        }

        $invoice->setJournal($journal);
        $invoice->setNumber(Sequence::next($em, Invoice::class, 'number', $company, match ($invoice->getType()) {
            InvoiceType::CUSTOMER_INVOICE => 'FAC',
            InvoiceType::CUSTOMER_REFUND => 'AVC',
            InvoiceType::SUPPLIER_BILL => 'FRN',
            InvoiceType::SUPPLIER_REFUND => 'AVF',
        }));

        // Côté « tiers » au débit pour une facture client, au crédit pour une facture fournisseur.
        $partnerDebit = !$supplierSide xor $invoice->isRefund();
        $partner = (string) $invoice->getPartnerName();

        $entry = $this->newEntry($em, $company, $journal, $invoice->getInvoiceDate(), sprintf('%s %s', $invoice->getNumber(), $partner), (string) $invoice->getNumber());
        $counterparts = [];
        foreach ($invoice->getLines() as $line) {
            /** @var InvoiceLine $line */
            $amount = ExchangeRates::convert($company, $line->getSubtotal(), $rate);
            if ($amount > 0) {
                // Le compte analytique de la ligne suit le produit ou la charge (jamais le tiers ni la TVA).
                $counterparts[] = $this->line($line->getAccount() ?? $defaultLineAccount, $amount, !$partnerDebit, $partner, $line->getDescription())->setAnalyticAccount($line->getAnalyticAccount());
            }
        }
        $tax = ExchangeRates::convert($company, $invoice->getTaxAmount(), $rate);
        if ($tax > 0) {
            $counterparts[] = $this->line($taxAccount, $tax, !$partnerDebit, $partner, 'TVA');
        }

        $companyTotal = round(array_sum(array_map(static fn (JournalEntryLine $l) => $l->getDebit() + $l->getCredit(), $counterparts)), 2);
        $entry->addLine($this->line($partnerAccount, $companyTotal, $partnerDebit, $partner, $invoice->getNumber()));
        foreach ($counterparts as $counterpart) {
            $entry->addLine($counterpart);
        }
        $invoice->setExchangeRate($rate)->setCompanyTotal($companyTotal)->setCompanyPaid(0.0);

        $error = $this->postEntry($entry);
        if ($error) {
            return $error;
        }

        $em->persist($entry);
        $invoice->setStatus(InvoiceStatus::POSTED)->setPostedAt(new \DateTime());

        return null;
    }

    /** Écriture de trésorerie d'un règlement et mise à jour de la facture. */
    public function postPayment(Payment $payment, EntityManagerInterface $em): ?string
    {
        $invoice = $payment->getInvoice();
        if (!$invoice || InvoiceStatus::POSTED !== $invoice->getStatus()) {
            return 'accounting.payment.invoice_not_posted';
        }

        if ($payment->getAmount() - $invoice->getAmountDue() > 0.005) {
            return 'accounting.payment.exceeds_due';
        }

        $company = $invoice->getCompany();
        $journal = $payment->getJournal();
        $cash = $journal?->getDefaultAccount();
        $partnerAccount = $this->account($em, $company, $invoice->isSupplierSide() ? self::PAYABLE : self::RECEIVABLE);

        if (!$journal || !$cash || !$partnerAccount) {
            return 'accounting.account_missing';
        }

        // Cours : celui de la facture pour solder le compte du tiers, celui du
        // jour du règlement pour la trésorerie ; l'écart est un gain ou une
        // perte de change.
        $invoiceRate = $invoice->getExchangeRate() ?? 1.0;
        $paymentRate = ExchangeRates::rate($em, $company, $invoice->getCurrency(), $payment->getPaymentDate() ?? new \DateTime('today'));
        if (null === $paymentRate) {
            return ExchangeRates::MISSING;
        }
        $companyTotal = $invoice->getCompanyTotal() ?? ExchangeRates::convert($company, $invoice->getTotal(), $invoiceRate);
        $settlesInvoice = $invoice->getAmountDue() - $payment->getAmount() <= 0.005;
        // Le dernier règlement solde exactement le reste du compte du tiers.
        $cleared = $settlesInvoice
            ? round($companyTotal - $invoice->getCompanyPaid(), 2)
            : ExchangeRates::convert($company, $payment->getAmount(), $invoiceRate);
        $received = ExchangeRates::convert($company, $payment->getAmount(), $paymentRate);

        // Encaissement client : trésorerie au débit ; règlement fournisseur : au crédit.
        $cashDebit = !$invoice->isSupplierSide() xor $invoice->isRefund();
        $partner = (string) $invoice->getPartnerName();
        $label = sprintf('Règlement %s %s', $invoice->getNumber(), $partner);

        $entry = $this->newEntry($em, $company, $journal, $payment->getPaymentDate(), $label, (string) $invoice->getNumber());
        $entry->addLine($this->line($cash, $received, $cashDebit, $partner, $payment->getReference()));
        $entry->addLine($this->line($partnerAccount, $cleared, !$cashDebit, $partner, $invoice->getNumber()));

        // Écart de change : solde de l'écriture (positif = au débit = perte).
        $gap = round($cashDebit ? $cleared - $received : $received - $cleared, 2);
        if (abs($gap) >= 0.005) {
            $fxAccount = ChartOfAccounts::ensure($em, $company, $gap > 0 ? self::FX_LOSS : self::FX_GAIN);
            $entry->addLine($this->line($fxAccount, abs($gap), $gap > 0, $partner, $invoice->getNumber()));
        }

        if ($error = $this->postEntry($entry)) {
            return $error;
        }

        $em->persist($entry);
        $payment->setEntry($entry)->setCompanyAmount($received);
        $invoice->setAmountPaid(round($invoice->getAmountPaid() + $payment->getAmount(), 2));
        $invoice->setCompanyPaid(round($invoice->getCompanyPaid() + $cleared, 2));

        if ($invoice->getAmountDue() <= 0.005) {
            $invoice->setStatus(InvoiceStatus::PAID);
            // Facture soldée : elle et ses règlements sont lettrés ensemble.
            Reconciler::reconcileIfBalanced($em, Reconciler::openLinesOfDocument($em, $company, $partnerAccount, (string) $invoice->getNumber(), $entry->getLines()->toArray()));
        }

        return null;
    }

    /** Annule l'effet d'un règlement supprimé : contre-passation et solde de la facture. */
    public function reversePayment(Payment $payment, EntityManagerInterface $em): void
    {
        $invoice = $payment->getInvoice();
        $entry = $payment->getEntry();

        if ($entry && $invoice) {
            foreach ($entry->getLines() as $line) {
                if ($line->getAccount()?->isReconcilable()) {
                    $invoice->setCompanyPaid(max(0.0, round($invoice->getCompanyPaid() - $line->getDebit() - $line->getCredit(), 2)));
                }
            }
        }

        if ($entry) {
            $reversal = $this->newEntry($em, $entry->getCompany(), $entry->getJournal(), new \DateTime('today'), 'Annulation '.$entry->getLabel(), $entry->getReference());
            foreach ($entry->getLines() as $line) {
                $reversal->addLine((new JournalEntryLine())
                    ->setAccount($line->getAccount())
                    ->setLabel($line->getLabel())
                    ->setPartner($line->getPartner())
                    ->setDebit($line->getCredit())
                    ->setCredit($line->getDebit())
                    ->setAnalyticAccount($line->getAnalyticAccount()));
            }
            $this->postEntry($reversal);
            $em->persist($reversal);
            $payment->setEntry(null)->setCompanyAmount(null);

            // La facture redevient ouverte : son lettrage est défait, et le
            // règlement annulé est lettré avec sa contre-passation.
            $partnerLines = [];
            foreach ($entry->getLines() as $i => $line) {
                if ($line->getAccount()?->isReconcilable()) {
                    if ($line->getReconcileCode()) {
                        Reconciler::unreconcile($em, $entry->getCompany(), $line->getReconcileCode());
                    }
                    $partnerLines[] = $line;
                    $partnerLines[] = $reversal->getLines()->get($i);
                }
            }
            if (EntryStatus::POSTED === $reversal->getStatus()) {
                Reconciler::reconcileIfBalanced($em, $partnerLines);
            }
        }

        if ($invoice) {
            $invoice->setAmountPaid(max(0, round($invoice->getAmountPaid() - $payment->getAmount(), 2)));
            if (InvoiceStatus::PAID === $invoice->getStatus() && $invoice->getAmountDue() > 0.005) {
                $invoice->setStatus(InvoiceStatus::POSTED);
            }
        }
    }

    /**
     * Valide une écriture : équilibrée, au moins deux lignes, datée dans une
     * période ouverte. Seule la clôture d'exercice écrit dans une période
     * verrouillée (`$yearEnd`).
     */
    public function postEntry(JournalEntry $entry, bool $yearEnd = false): ?string
    {
        $entry->recomputeTotals();

        if (!$entry->isBalanced()) {
            return 'accounting.entry.unbalanced';
        }

        if (!$yearEnd && ($lock = FiscalYears::lockViolation($this->em, $entry->getCompany(), $entry->getEntryDate()))) {
            return $lock;
        }

        $entry->setStatus(EntryStatus::POSTED)->setPostedAt(new \DateTime());

        return null;
    }

    public function newEntry(EntityManagerInterface $em, ?Company $company, Journal $journal, ?\DateTimeInterface $date, string $label, ?string $source = null): JournalEntry
    {
        $entry = (new JournalEntry())
            ->setJournal($journal)
            ->setEntryDate($date ?? new \DateTime('today'))
            ->setLabel(mb_substr($label, 0, 255))
            ->setSourceDocument($source)
            ->setReference(Sequence::next($em, JournalEntry::class, 'reference', $company, $journal->getCode()));
        $entry->setCompany($company);

        return $entry;
    }

    /** Compte d'un rôle (« receivable ») ou d'un numéro, dans le plan de la société. */
    public function account(EntityManagerInterface $em, ?Company $company, string $roleOrCode): ?Account
    {
        return $em->getRepository(Account::class)->findOneBy(['company' => $company, 'code' => Localization::account($company, $roleOrCode)]);
    }

    public function journal(EntityManagerInterface $em, ?Company $company, JournalType $type): ?Journal
    {
        return $em->getRepository(Journal::class)->findOneBy(['company' => $company, 'type' => $type, 'active' => true]);
    }

    private function line(Account $account, float $amount, bool $debit, ?string $partner, ?string $label): JournalEntryLine
    {
        return (new JournalEntryLine())
            ->setAccount($account)
            ->setPartner($partner ? mb_substr($partner, 0, 200) : null)
            ->setLabel($label ? mb_substr($label, 0, 255) : null)
            ->setDebit($debit ? round($amount, 2) : 0.0)
            ->setCredit($debit ? 0.0 : round($amount, 2));
    }
}
