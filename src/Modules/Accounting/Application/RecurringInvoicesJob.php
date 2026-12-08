<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Core\Schedule\JobResult;
use App\Core\Schedule\ScheduledJob;
use App\Modules\Accounting\Domain\Entity\RecurringInvoice;
use App\Modules\Accounting\Domain\Enum\RecurringStatus;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;

/**
 * Factures récurrentes : chaque matin, une facture par échéance arrivée des
 * contrats actifs, toutes sociétés confondues. Activée à l'installation : elle
 * n'agit que sur les contrats que l'entreprise a elle-même activés.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class RecurringInvoicesJob implements ScheduledJob
{
    public function __construct(private readonly EntityManagerInterface $em, private readonly RecurringBilling $billing, private readonly LoggerInterface $logger)
    {
    }

    public function name(): string
    {
        return 'accounting.recurring_invoices';
    }

    public function module(): ?string
    {
        return 'accounting';
    }

    public function defaultRule(): string
    {
        return 'daily:06:30';
    }

    public function enabledByDefault(): bool
    {
        return true;
    }

    public function options(): array
    {
        return [];
    }

    public function run(\DateTimeImmutable $now, array $options): JobResult
    {
        $ids = $this->em->createQueryBuilder()->select('r.id')->from(RecurringInvoice::class, 'r')
            ->where('r.status = :active AND r.nextDate <= :today')
            ->setParameter('active', RecurringStatus::ACTIVE)
            ->setParameter('today', $now->setTime(0, 0))
            ->orderBy('r.nextDate', 'ASC')
            ->setMaxResults(500)
            ->getQuery()->getSingleColumnResult();

        $invoices = 0;
        $contracts = 0;
        $problems = 0;
        foreach ($ids as $id) {
            $contract = $this->em->find(RecurringInvoice::class, $id);
            if (!$contract instanceof RecurringInvoice) {
                continue;
            }
            try {
                $issued = $this->billing->issueDue($contract, $this->em, $now);
            } catch (\Throwable $e) {
                // Un contrat en échec n'empêche pas les autres.
                $this->logger->error('Facture récurrente non émise', ['contract' => (string) $id, 'error' => $e->getMessage()]);
                ++$problems;
                if (!$this->em->isOpen()) {
                    throw $e;
                }
                continue;
            }
            $invoices += count($issued);
            $contracts += [] === $issued ? 0 : 1;
            $problems += null !== $contract->getLastError() ? 1 : 0;
        }

        return $invoices > 0
            ? JobResult::ok('accounting.recurring_issued', ['%count%' => $invoices, '%contracts%' => $contracts, '%problems%' => $problems])
            : JobResult::idle('accounting.recurring_none');
    }
}
