<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application\Portal;

use App\Modules\Accounting\Domain\Entity\RecurringInvoice;
use App\Modules\Accounting\Domain\Enum\RecurringStatus;
use App\Modules\CRM\Application\Portal\AbstractPortalSection;
use App\Modules\CRM\Domain\Entity\Customer;
use Doctrine\ORM\QueryBuilder;

/**
 * Contrats de facturation récurrente du client (abonnements, maintenance) :
 * rythme, montant par échéance, prochaine facture. Les brouillons restent internes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ContractsSection extends AbstractPortalSection
{
    private const TONES = ['active' => 'success', 'paused' => 'warning', 'ended' => 'neutral'];

    public function code(): string
    {
        return 'contracts';
    }

    public function module(): string
    {
        return 'accounting';
    }

    public function position(): int
    {
        return 40;
    }

    public function count(Customer $customer): int
    {
        return (int) $this->query($customer)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();
    }

    public function list(Customer $customer, int $page, int $limit, string $locale): array
    {
        $page = $this->paginate($this->query($customer)->orderBy('e.status', 'ASC')->addOrderBy('e.nextDate', 'ASC'), $page, $limit);

        return ['total' => $page['total'], 'items' => array_map(fn (RecurringInvoice $c) => [
            'id' => (string) $c->getId(),
            'number' => $c->getNumber(),
            'title' => $c->getName(),
            'date' => self::date($c->getStartDate()),
            'dueDate' => self::date($c->getNextDate()),
            'dueLabel' => $this->label('field.next_invoice', $locale),
            'amount' => self::money($c->getTotal(), $c->getCurrency()),
            'currency' => $c->getCurrency(),
            'status' => $c->getStatus()->value,
            'statusLabel' => $this->enum('accounting_recurring_status', $c->getStatus()->value, $locale),
            'tone' => self::TONES[$c->getStatus()->value] ?? 'neutral',
            'pdf' => false,
            'actions' => [],
            'details' => array_values(array_filter([
                ['label' => $this->label('field.frequency', $locale), 'value' => $this->enum('accounting_recurring_frequency', $c->getFrequency()->value, $locale)
                    .($c->getIntervalCount() > 1 ? ' × '.$c->getIntervalCount() : '')],
                null !== $c->getEndDate() ? ['label' => $this->label('field.end', $locale), 'value' => self::date($c->getEndDate()), 'type' => 'date'] : null,
            ])),
        ], $page['items'])];
    }

    private function query(Customer $customer): QueryBuilder
    {
        return $this->em->createQueryBuilder()->select('e')->from(RecurringInvoice::class, 'e')
            ->where('e.customer = :customer AND e.status <> :draft')
            ->setParameter('customer', $customer)->setParameter('draft', RecurringStatus::DRAFT);
    }
}
