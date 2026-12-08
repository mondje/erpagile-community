<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Crud\Sequence;
use App\Modules\Accounting\Application\RecurringBilling;
use App\Modules\Accounting\Domain\Entity\AnalyticAccount;
use App\Modules\Accounting\Domain\Entity\RecurringInvoice;
use App\Modules\Accounting\Domain\Entity\RecurringInvoiceLine;
use App\Modules\Accounting\Domain\Enum\RecurringFrequency;
use App\Modules\Accounting\Domain\Enum\RecurringStatus;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\Product;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Contrats de facturation récurrente (`ABO-`) : en-tête, lignes du moteur,
 * activation, suspension, arrêt, et « Facturer maintenant » (échéances
 * arrivées, ou la prochaine en avance). Les factures émises se lisent dans
 * les factures clients (`?recurringId=`).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/recurring-invoices', name: 'accounting_recurring_invoices_')]
class RecurringInvoiceController extends ResourceController
{
    public function __construct(private readonly RecurringBilling $billing)
    {
    }

    protected static function entityClass(): string
    {
        return RecurringInvoice::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'recurring_invoices';
    }

    protected static function relations(): array
    {
        return ['customer' => Customer::class];
    }

    protected static function enums(): array
    {
        return ['frequency' => RecurringFrequency::class];
    }

    protected static function dates(): array
    {
        return ['startDate', 'endDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['number', 'status', 'nextDate', 'occurrences', 'lastInvoiceDate', 'lastInvoiceNumber', 'lastError', 'subtotal', 'taxAmount', 'total'];
    }

    protected static function searchFields(): array
    {
        return ['number', 'name', 'reference', 'customer.name'];
    }

    protected static function sortFields(): array
    {
        return ['number', 'name', 'nextDate', 'startDate', 'total', 'createdAt'];
    }

    protected static function filters(): array
    {
        return [
            'status' => ['status'],
            'frequency' => ['frequency'],
            'customerId' => ['customer', 'ref'],
        ];
    }

    protected static function defaultSort(): array
    {
        return ['nextDate', 'ASC'];
    }

    protected static function lineSpec(): ?array
    {
        return ['class' => RecurringInvoiceLine::class, 'parent' => 'recurringInvoice', 'collection' => 'lines', 'relations' => ['product' => Product::class, 'analyticAccount' => AnalyticAccount::class], 'readOnly' => ['subtotal', 'taxAmount', 'total']];
    }

    /** `due=true` : contrats actifs dont une échéance est arrivée. */
    protected function customizeList(QueryBuilder $qb, Request $request): void
    {
        if ('true' === $request->query->get('due')) {
            $qb->andWhere('e.status = :active AND e.nextDate <= :today')->setParameter('active', RecurringStatus::ACTIVE)->setParameter('today', new \DateTime('today'));
        }
    }

    protected function lineLock(object $parent): ?string
    {
        /* @var RecurringInvoice $parent */
        return RecurringStatus::ENDED === $parent->getStatus() ? 'accounting.recurring.ended' : null;
    }

    protected function recompute(object $parent, EntityManagerInterface $em): void
    {
        /* @var RecurringInvoice $parent */
        $parent->recomputeTotals();
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /* @var RecurringInvoice $entity */
        if ($creating) {
            $entity->setNumber(Sequence::next($em, RecurringInvoice::class, 'number', $entity->getCompany(), 'ABO', false));
            if (null === $entity->getStartDate()) {
                $entity->setStartDate(new \DateTime('today'));
            }
        }
        $entity->refreshNextDate();
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var RecurringInvoice $entity */
        if (RecurringStatus::ENDED === $entity->getStatus() && !$creating) {
            return ['status' => ['accounting.recurring.ended']];
        }
        if (!$creating && $entity->getOccurrences() > 0) {
            // Les échéances déjà facturées se lisent depuis la date de départ et le rythme.
            $original = $em->getUnitOfWork()->getOriginalEntityData($entity);
            $start = $original['startDate'] ?? null;
            if (($start instanceof \DateTimeInterface && $start->format('Y-m-d') !== $entity->getStartDate()?->format('Y-m-d'))
                || ($original['frequency'] ?? $entity->getFrequency()) !== $entity->getFrequency()
                || ($original['intervalCount'] ?? $entity->getIntervalCount()) !== $entity->getIntervalCount()) {
                return ['startDate' => ['accounting.recurring.schedule_locked']];
            }
        }

        return [];
    }

    /** Un contrat qui a déjà facturé se termine, il ne se supprime pas (ses factures le citent). */
    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function delete(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_recurring_invoices', 'accounting');
        /** @var RecurringInvoice $contract */
        $contract = $this->getEntityOr404AndCheckCompany($em, RecurringInvoice::class, $id, $request);
        if ($contract->getOccurrences() > 0) {
            $message = $this->getTranslator()->trans('accounting.recurring.delete_issued', [], 'validators');

            return $this->json(['title' => $message, 'violations' => ['status' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return parent::delete($id, $request, $em);
    }

    #[Route(path: '/{id}/activate', name: 'activate', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function activate(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (RecurringInvoice $contract) {
            if (!in_array($contract->getStatus(), [RecurringStatus::DRAFT, RecurringStatus::PAUSED], true)) {
                return 'accounting.recurring.invalid_transition';
            }
            if ($contract->getLines()->isEmpty() || $contract->getTotal() <= 0) {
                return 'accounting.recurring.empty';
            }
            $contract->refreshNextDate();
            if (null === $contract->getNextDate()) {
                return 'accounting.recurring.past_end';
            }
            $contract->setStatus(RecurringStatus::ACTIVE);

            return null;
        }, permission: 'manage_recurring_invoices');
    }

    #[Route(path: '/{id}/pause', name: 'pause', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function pause(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (RecurringInvoice $contract) {
            if (RecurringStatus::ACTIVE !== $contract->getStatus()) {
                return 'accounting.recurring.invalid_transition';
            }
            $contract->setStatus(RecurringStatus::PAUSED);

            return null;
        }, permission: 'manage_recurring_invoices');
    }

    #[Route(path: '/{id}/end', name: 'end', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function end(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (RecurringInvoice $contract) {
            if (RecurringStatus::ENDED === $contract->getStatus()) {
                return 'accounting.recurring.invalid_transition';
            }
            $contract->setStatus(RecurringStatus::ENDED);

            return null;
        }, permission: 'manage_recurring_invoices');
    }

    /**
     * Facturer maintenant : toutes les échéances arrivées ; s'il n'y en a pas,
     * la prochaine, en avance (datée de son échéance). Contrat actif seulement.
     */
    #[Route(path: '/{id}/generate', name: 'generate', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function generate(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_invoices', 'accounting');
        /** @var RecurringInvoice $contract */
        $contract = $this->getEntityOr404AndCheckCompany($em, RecurringInvoice::class, $id, $request);
        if ($contract->isAutoPost()) {
            $this->denyAccessUnlessGranted('post_invoices', 'accounting');
        }
        $t = $this->getTranslator();
        $refuse = fn (string $key) => $this->json(['title' => $t->trans($key, [], 'validators'), 'violations' => ['status' => [$t->trans($key, [], 'validators')]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        if (RecurringStatus::ACTIVE !== $contract->getStatus()) {
            return $refuse('accounting.recurring.not_active');
        }
        if (null === $contract->getNextDate()) {
            return $refuse('accounting.recurring.past_end');
        }

        $issued = $this->billing->issueDue($contract, $em, new \DateTimeImmutable('today'));
        if ([] === $issued) {
            $issued[] = $this->billing->issueNext($contract, $em);
        }
        $last = end($issued);

        return $this->json([
            'invoices' => array_map(static fn ($i) => ['id' => (string) $i->getId(), 'number' => $i->getNumber(), 'status' => $i->getStatus()->value, 'invoiceDate' => $i->getInvoiceDate()?->format('Y-m-d'), 'total' => $i->getTotal()], $issued),
            'resultId' => (string) $last->getId(),
            'message' => $t->trans('accounting.recurring.generated', ['%count%' => count($issued)], 'validators'),
            'warning' => $contract->getLastError(),
        ], Response::HTTP_CREATED);
    }
}
