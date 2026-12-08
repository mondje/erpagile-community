<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Core\Localization\Localization;
use App\Core\Notification\Notifier;
use App\Modules\Accounting\Domain\Entity\Invoice;
use App\Modules\Accounting\Domain\Entity\InvoiceLine;
use App\Modules\Accounting\Domain\Entity\RecurringInvoice;
use App\Modules\Accounting\Domain\Enum\InvoiceStatus;
use App\Modules\Accounting\Domain\Enum\InvoiceType;
use App\Modules\Accounting\Domain\Enum\RecurringStatus;
use App\Modules\Accounting\Service\Poster;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Émission des factures d'un contrat récurrent.
 *
 * Une facture par échéance arrivée (au plus `MAX_CATCH_UP` d'un coup, pour
 * qu'un contrat repris de loin ne noie pas la comptabilité), datée de son
 * échéance, avec les lignes du contrat et la période couverte dans les notes.
 * Origine `recurring:{contrat}:{date}` : une échéance n'est jamais facturée
 * deux fois, même relancée. Comptabilisée puis envoyée si le contrat le
 * demande ; un refus (compte manquant, client sans email…) laisse la facture
 * en brouillon ou non envoyée, noté sur le contrat, sans bloquer les suivantes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class RecurringBilling
{
    public const MAX_CATCH_UP = 12;

    public function __construct(
        private readonly Poster $poster,
        private readonly InvoiceMailer $mailer,
        private readonly TranslatorInterface $translator,
        private readonly Notifier $notifier,
    ) {
    }

    /**
     * Factures des échéances arrivées à $today.
     *
     * @return list<Invoice>
     */
    public function issueDue(RecurringInvoice $contract, EntityManagerInterface $em, \DateTimeInterface $today): array
    {
        $issued = [];
        $limit = \DateTimeImmutable::createFromInterface($today)->setTime(0, 0);
        while (RecurringStatus::ACTIVE === $contract->getStatus() && count($issued) < self::MAX_CATCH_UP) {
            $next = $contract->getNextDate();
            if (null === $next || \DateTimeImmutable::createFromInterface($next)->setTime(0, 0) > $limit) {
                break;
            }
            $issued[] = $this->issueNext($contract, $em);
        }

        return $issued;
    }

    /** Facture de la prochaine échéance, même à venir (« Facturer maintenant »). */
    public function issueNext(RecurringInvoice $contract, EntityManagerInterface $em): Invoice
    {
        $n = $contract->getOccurrences();
        [$from, $to] = $contract->period($n);
        $date = \DateTime::createFromImmutable($from);
        $origin = sprintf('recurring:%s:%s', $contract->getId(), $from->format('Y-m-d'));
        $company = $contract->getCompany();
        $locale = null !== $company ? Localization::language($company) : 'fr';

        // Déjà facturée (reprise après une interruption) : on passe à la suivante.
        foreach ($em->getRepository(Invoice::class)->findBy(['company' => $company, 'origin' => $origin]) as $existing) {
            if (InvoiceStatus::CANCELLED !== $existing->getStatus()) {
                $contract->markIssued($date, $existing->getNumber());
                $em->flush();

                return $existing;
            }
        }

        $period = $this->translator->trans('accounting.recurring.period', ['%from%' => $this->date($from, $locale), '%to%' => $this->date($to, $locale)], 'validators', $locale);
        $invoice = (new Invoice())
            ->setType(InvoiceType::CUSTOMER_INVOICE)
            ->setCustomer($contract->getCustomer())
            ->setCurrency($contract->getCurrency())
            ->setInvoiceDate($date)
            ->setDueDate((clone $date)->modify(sprintf('+%d days', $contract->getDueDays())))
            ->setReference($contract->getReference() ?? $contract->getNumber())
            ->setOrigin($origin)
            ->setNotes(trim(($contract->getNotes() ?? '')."\n\n".$period));
        if (null !== $company) {
            $invoice->setCompany($company);
        }
        $position = 0;
        foreach ($contract->getLines() as $source) {
            $invoice->getLines()->add((new InvoiceLine())
                ->setInvoice($invoice)
                ->setProduct($source->getProduct())
                ->setAnalyticAccount($source->getAnalyticAccount())
                ->setDescription($source->getDescription())
                ->setQuantity($source->getQuantity())
                ->setUnitPrice($source->getUnitPrice())
                ->setDiscount($source->getDiscount())
                ->setTaxRate($source->getTaxRate())
                ->setPosition($position++));
        }
        $invoice->recomputeTotals();
        $em->persist($invoice);
        $em->flush();

        $problems = [];
        if ($contract->isAutoPost()) {
            $refused = $this->poster->postInvoice($invoice, $em);
            if (null !== $refused) {
                $problems[] = $this->translator->trans('accounting.recurring.post_failed', ['%reason%' => $this->translator->trans($refused, [], 'validators', $locale)], 'validators', $locale);
            } else {
                $em->flush();
                if ($contract->isAutoSend()) {
                    try {
                        $this->mailer->send($invoice, locale: $locale);
                    } catch (\DomainException $e) {
                        $problems[] = $this->translator->trans('accounting.recurring.send_failed', ['%reason%' => $this->translator->trans($e->getMessage(), [], 'validators', $locale)], 'validators', $locale);
                    }
                }
            }
        }
        $contract->setLastError([] === $problems ? null : implode(' ', $problems));
        if ([] !== $problems) {
            $this->notifier->notify($this->notifier->ownerOrAdmins($contract->getCreatedBy(), $company), 'recurring', 'recurring.incident',
                ['%number%' => (string) $contract->getNumber(), '%name%' => $contract->getName(), '%reason%' => implode(' ', $problems)],
                '/accounting/recurring-invoices/'.$contract->getId(), company: $company);
        }
        $contract->markIssued($date, $invoice->getNumber());
        $em->flush();

        return $invoice;
    }

    private function date(?\DateTimeImmutable $date, string $locale): string
    {
        if (null === $date) {
            return '';
        }
        $formatter = new \IntlDateFormatter($locale, \IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE, 'UTC');

        return (string) $formatter->format($date->setTimezone(new \DateTimeZone('UTC'))->setTime(12, 0));
    }
}
