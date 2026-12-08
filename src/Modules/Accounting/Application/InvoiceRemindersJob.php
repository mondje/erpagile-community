<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Core\Schedule\JobResult;
use App\Core\Schedule\ScheduledJob;
use App\Modules\Accounting\Domain\Entity\Invoice;
use App\Modules\Accounting\Domain\Enum\InvoiceStatus;
use App\Modules\Accounting\Domain\Enum\InvoiceType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Relance automatique des factures clients échues et impayées : N jours après
 * l'échéance, puis tous les M jours, K relances au plus (même e-mail que
 * « Relancer le client »). Désactivée à l'installation : elle écrit aux
 * clients, l'entreprise choisit de l'activer.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class InvoiceRemindersJob implements ScheduledJob
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly InvoiceMailer $mailer, private readonly LoggerInterface $logger)
    {
    }

    public function name(): string
    {
        return 'accounting.invoice_reminders';
    }

    public function module(): ?string
    {
        return 'accounting';
    }

    public function defaultRule(): string
    {
        return 'daily:08:30';
    }

    public function enabledByDefault(): bool
    {
        return false;
    }

    public function options(): array
    {
        return [
            'afterDays' => ['default' => 3, 'min' => 0, 'max' => 90],
            'everyDays' => ['default' => 7, 'min' => 1, 'max' => 90],
            'maxReminders' => ['default' => 3, 'min' => 1, 'max' => 10],
        ];
    }

    public function run(\DateTimeImmutable $now, array $options): JobResult
    {
        $dueBefore = $now->setTime(0, 0)->modify('-'.$options['afterDays'].' days');
        $lastBefore = $now->modify('-'.$options['everyDays'].' days');
        /** @var list<Invoice> $invoices */
        $invoices = $this->em->createQueryBuilder()->select('i')->from(Invoice::class, 'i')
            ->where('i.type = :type AND i.status = :posted AND i.dueDate < :dueBefore')
            ->andWhere('i.reminderCount < :max')
            ->andWhere('i.lastReminderAt IS NULL OR i.lastReminderAt < :lastBefore')
            ->setParameter('type', InvoiceType::CUSTOMER_INVOICE)
            ->setParameter('posted', InvoiceStatus::POSTED)
            ->setParameter('dueBefore', $dueBefore)
            ->setParameter('max', $options['maxReminders'])
            ->setParameter('lastBefore', $lastBefore)
            ->orderBy('i.dueDate', 'ASC')
            ->setMaxResults(200)
            ->getQuery()->getResult();

        $sent = 0;
        $missing = 0;
        foreach ($invoices as $invoice) {
            if ($invoice->getAmountDue() <= 0) {
                continue;
            }
            try {
                $this->mailer->send($invoice, reminder: true);
                $this->em->flush();
                ++$sent;
            } catch (\DomainException $e) {
                if ('accounting.invoice.send_no_email' === $e->getMessage()) {
                    ++$missing;
                    continue;
                }
                $this->logger->warning('Relance automatique non envoyée', ['invoice' => (string) $invoice->getId(), 'reason' => $e->getMessage()]);
            }
        }

        return $sent > 0
            ? JobResult::ok('accounting.reminders_sent', ['%count%' => $sent, '%missing%' => $missing])
            : JobResult::idle($missing > 0 ? 'accounting.reminders_no_email' : 'accounting.reminders_none', ['%missing%' => $missing]);
    }
}
