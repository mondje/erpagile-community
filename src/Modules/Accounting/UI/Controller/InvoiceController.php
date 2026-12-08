<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Document\PdfRenderer;
use App\Modules\Accounting\Application\InvoiceMailer;
use App\Modules\Accounting\Domain\Entity\Account;
use App\Modules\Accounting\Domain\Entity\AnalyticAccount;
use App\Modules\Accounting\Domain\Entity\Invoice;
use App\Modules\Accounting\Domain\Entity\InvoiceLine;
use App\Modules\Accounting\Domain\Entity\Journal;
use App\Modules\Accounting\Domain\Enum\InvoiceStatus;
use App\Modules\Accounting\Domain\Enum\InvoiceType;
use App\Modules\Accounting\Infrastructure\Document\InvoiceDocument;
use App\Modules\Accounting\Service\Poster;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\CRM\Domain\Entity\SalesOrder;
use App\Modules\Purchase\Domain\Entity\Supplier;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Factures clients et fournisseurs, avoirs.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/invoices', name: 'accounting_invoices_')]
class InvoiceController extends ResourceController
{
    public function __construct(private readonly Poster $poster, private readonly \App\Modules\Accounting\Application\EInvoice\EInvoicing $einvoicing)
    {
    }

    protected static function entityClass(): string
    {
        return Invoice::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'invoices';
    }

    protected static function relations(): array
    {
        return ['customer' => Customer::class, 'supplier' => Supplier::class, 'journal' => Journal::class];
    }

    protected static function enums(): array
    {
        return ['type' => InvoiceType::class];
    }

    protected static function dates(): array
    {
        return ['invoiceDate', 'dueDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['number', 'status', 'origin', 'exchangeRate', 'companyTotal', 'companyPaid', 'sentAt', 'sentTo', 'subtotal', 'taxAmount', 'total', 'amountPaid', 'amountDue', 'postedAt', 'lines', 'partnerName', 'overdue'];
    }

    protected static function searchFields(): array
    {
        return ['number', 'reference'];
    }

    protected static function sortFields(): array
    {
        return ['invoiceDate', 'dueDate', 'number', 'total', 'createdAt'];
    }

    protected static function filters(): array
    {
        return [
            'type' => ['type'],
            'status' => ['status'],
            'customerId' => ['customer', 'ref'],
            'supplierId' => ['supplier', 'ref'],
            'from' => ['invoiceDate', 'gte'],
            'to' => ['invoiceDate', 'lte'],
        ];
    }

    protected static function defaultSort(): array
    {
        return ['invoiceDate', 'DESC'];
    }

    protected static function lineSpec(): ?array
    {
        return ['class' => InvoiceLine::class, 'parent' => 'invoice', 'collection' => 'lines', 'relations' => ['product' => Product::class, 'account' => Account::class, 'analyticAccount' => AnalyticAccount::class], 'readOnly' => ['subtotal', 'taxAmount', 'total']];
    }

    /** `side=customer|supplier` restreint la liste aux factures de vente ou d'achat. */
    protected function customizeList(QueryBuilder $qb, Request $request): void
    {
        $side = $request->query->get('side');

        if ('customer' === $side) {
            $qb->andWhere('e.type IN (:types)')->setParameter('types', [InvoiceType::CUSTOMER_INVOICE, InvoiceType::CUSTOMER_REFUND]);
        } elseif ('supplier' === $side) {
            $qb->andWhere('e.type IN (:types)')->setParameter('types', [InvoiceType::SUPPLIER_BILL, InvoiceType::SUPPLIER_REFUND]);
        }

        // Factures émises par un contrat récurrent (origine « recurring:{contrat}:{échéance} »).
        $recurring = $request->query->get('recurringId');
        if (is_string($recurring) && 1 === preg_match('/^[0-9a-f-]{36}$/i', $recurring)) {
            $qb->andWhere('e.origin LIKE :recurring')->setParameter('recurring', 'recurring:'.strtolower($recurring).':%');
        }

        if ('true' === $request->query->get('overdue')) {
            $qb->andWhere('e.status = :posted AND e.dueDate < :today')->setParameter('posted', InvoiceStatus::POSTED)->setParameter('today', new \DateTime('today'));
        }
    }

    protected function lineLock(object $parent): ?string
    {
        /* @var Invoice $parent */
        return InvoiceStatus::DRAFT === $parent->getStatus() ? null : 'accounting.invoice.locked';
    }

    protected function recompute(object $parent, EntityManagerInterface $em): void
    {
        /* @var Invoice $parent */
        $parent->recomputeTotals();
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var Invoice $entity */
        if ($creating && null === $entity->getInvoiceDate()) {
            $entity->setInvoiceDate(new \DateTime('today'));
        }

        // Échéance déduite des conditions du fournisseur, à défaut 30 jours.
        if (null === $entity->getDueDate() && $entity->getInvoiceDate()) {
            $days = $entity->isSupplierSide() ? ($entity->getSupplier()?->getPaymentTermDays() ?? 30) : 30;
            $entity->setDueDate((clone \DateTime::createFromInterface($entity->getInvoiceDate()))->modify(sprintf('+%d days', $days)));
        }
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /* @var Invoice $entity */
        return !$creating && InvoiceStatus::DRAFT !== $entity->getStatus() ? ['status' => ['accounting.invoice.locked']] : [];
    }

    #[Route(path: '/{id}/post', name: 'post', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function post(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('post_invoices', 'accounting');

        return $this->transition($id, $request, $em, function (Invoice $invoice) use ($em, $request): ?string {
            $refused = $this->poster->postInvoice($invoice, $em);
            // Certification électronique automatique (pays qui la prévoient) : un refus ne défait pas la comptabilisation,
            // il reste affiché sur la facture et se relance par « Certifier ».
            if (null === $refused && !$invoice->isSupplierSide() && $this->einvoicing->autoCertifies($invoice->getCompany())) {
                $em->flush();
                $this->einvoicing->tryCertify($invoice, $request->getLocale());
            }

            return $refused;
        }, permission: 'post_invoices');
    }

    /** Certification électronique (pays qui la prévoient) : la facture reçoit sa référence et son QR code. */
    #[Route(path: '/{id}/certify', name: 'certify', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function certify(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('post_invoices', 'accounting');
        /** @var Invoice $invoice */
        $invoice = $this->findOr404($id, $request, $em);
        $refused = $this->einvoicing->tryCertify($invoice, $request->getLocale());
        if (null !== $refused) {
            return $this->json(['title' => $refused, 'violations' => ['status' => [$refused]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json($invoice, context: ['groups' => ['summary', 'details']]);
    }

    #[Route(path: '/{id}/cancel', name: 'cancel', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function cancel(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (Invoice $invoice) {
            if (InvoiceStatus::DRAFT !== $invoice->getStatus()) {
                return 'accounting.invoice.cancel_posted';
            }

            $invoice->setStatus(InvoiceStatus::CANCELLED);

            return null;
        });
    }

    #[Route(path: '/{id}/reset', name: 'reset', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function reset(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (Invoice $invoice) {
            if (InvoiceStatus::CANCELLED !== $invoice->getStatus()) {
                return 'accounting.invoice.invalid_transition';
            }

            $invoice->setStatus(InvoiceStatus::DRAFT);

            return null;
        });
    }

    #[Route(path: '/stats', name: 'stats', methods: ['GET'], priority: 10)]
    public function stats(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_invoices', 'accounting');

        $company = $this->listCompany($request, $em);
        $qb = $em->createQueryBuilder()
            ->select('e.type AS type, e.status AS status, COUNT(e.id) AS n, SUM(e.total * COALESCE(e.exchangeRate, 1)) AS total, SUM(COALESCE(e.companyTotal - e.companyPaid, e.total - e.amountPaid)) AS due')
            ->from(Invoice::class, 'e')->groupBy('e.type, e.status');
        if ($company) {
            $qb->where('e.company = :company')->setParameter('company', $company);
        }

        $out = ['receivable' => 0.0, 'payable' => 0.0, 'invoiced' => 0.0, 'billed' => 0.0, 'drafts' => 0, 'overdue' => 0];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $type = $row['type'] instanceof InvoiceType ? $row['type'] : InvoiceType::from((string) $row['type']);
            $status = $row['status'] instanceof InvoiceStatus ? $row['status'] : InvoiceStatus::from((string) $row['status']);
            $sign = in_array($type, [InvoiceType::CUSTOMER_REFUND, InvoiceType::SUPPLIER_REFUND], true) ? -1 : 1;
            $supplier = in_array($type, [InvoiceType::SUPPLIER_BILL, InvoiceType::SUPPLIER_REFUND], true);

            if (InvoiceStatus::DRAFT === $status) {
                $out['drafts'] += (int) $row['n'];
                continue;
            }
            if (InvoiceStatus::CANCELLED === $status) {
                continue;
            }

            $out[$supplier ? 'billed' : 'invoiced'] += $sign * (float) $row['total'];
            $out[$supplier ? 'payable' : 'receivable'] += $sign * (float) $row['due'];
        }

        $overdue = $em->createQueryBuilder()->select('COUNT(e.id)')->from(Invoice::class, 'e')
            ->where('e.status = :posted AND e.dueDate < :today')->setParameter('posted', InvoiceStatus::POSTED)->setParameter('today', new \DateTime('today'));
        if ($company) {
            $overdue->andWhere('e.company = :company')->setParameter('company', $company);
        }
        $out['overdue'] = (int) $overdue->getQuery()->getSingleScalarResult();

        return $this->json(array_map(static fn ($v) => is_float($v) ? round($v, 2) : $v, $out));
    }

    /** PDF de la facture ou de l'avoir ; `?download=1` force le téléchargement, `?lang=en` la langue. */
    #[Route(path: '/{id}/pdf', name: 'pdf', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function pdf(string $id, Request $request, EntityManagerInterface $em, PdfRenderer $renderer): Response
    {
        $this->denyAccessUnlessGranted('view_invoices', 'accounting');
        /** @var Invoice $invoice */
        $invoice = $this->findOr404($id, $request, $em);

        return $renderer->response(InvoiceDocument::from($invoice), $invoice->getCompany());
    }

    /**
     * Facture brouillon d'une commande client : client, devise, lignes (article,
     * quantité, prix, remise, TVA de la commande). Une commande ne se facture
     * qu'une fois, sauf si sa facture a été annulée. Le brouillon se relit puis
     * se comptabilise comme toute facture.
     */
    #[Route(path: '/from-sales-order/{orderId}', name: 'from_sales_order', requirements: ['orderId' => RouteRequirements::UUID], methods: ['POST'], priority: 10)]
    public function fromSalesOrder(string $orderId, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_invoices', 'accounting');
        $t = $this->getTranslator();

        /** @var SalesOrder $order */
        $order = $this->getEntityOr404AndCheckCompany($em, SalesOrder::class, $orderId, $request);
        $refuse = fn (string $message) => $this->json(['title' => $message, 'violations' => ['status' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);

        if (!in_array($order->getStatus(), ['confirmed', 'processing', 'shipped', 'delivered'], true)) {
            return $refuse($t->trans('accounting.invoice.from_order_status', [], 'validators'));
        }
        if (null === $order->getCustomer()) {
            return $refuse($t->trans('accounting.invoice.order_no_customer', [], 'validators'));
        }

        $origin = 'sales_order:'.$order->getId();
        foreach ($em->getRepository(Invoice::class)->findBy(['company' => $order->getCompany(), 'origin' => $origin]) as $existing) {
            if (InvoiceStatus::CANCELLED !== $existing->getStatus()) {
                return $refuse($t->trans('accounting.invoice.already_invoiced', ['%number%' => $existing->getNumber() ?? $t->trans('accounting.invoice.draft_label', [], 'validators')], 'validators'));
            }
        }

        $invoice = (new Invoice())
            ->setType(InvoiceType::CUSTOMER_INVOICE)
            ->setCustomer($order->getCustomer())
            ->setCurrency($order->getCurrency())
            ->setInvoiceDate(new \DateTime('today'))
            ->setReference($order->getOrderNumber())
            ->setOrigin($origin);
        $invoice->setCompany($order->getCompany());
        $this->prepare($invoice, [], $em, true);

        $position = 0;
        foreach ($order->getItems() as $item) {
            $line = (new InvoiceLine())
                ->setInvoice($invoice)
                ->setProduct($item->getProduct())
                ->setDescription(mb_substr($item->getDescription(), 0, 255))
                ->setQuantity((float) $item->getQuantity())
                ->setUnitPrice($item->getUnitPrice())
                ->setDiscount($item->getDiscount())
                ->setTaxRate($order->getTaxRate())
                ->setPosition($position++);
            $invoice->getLines()->add($line);
        }
        $invoice->recomputeTotals();

        $em->persist($invoice);
        $em->flush();

        return $this->json($invoice, Response::HTTP_CREATED, context: ['groups' => ['summary', 'details']]);
    }

    /**
     * Envoie la facture comptabilisée par email, PDF joint : au client (son
     * adresse par défaut) ou à l'adresse saisie. Réponse à l'adresse de la société.
     */
    #[Route(path: '/{id}/send', name: 'send', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function send(string $id, Request $request, EntityManagerInterface $em, InvoiceMailer $mailer): Response
    {
        return $this->mail($id, $request, $em, $mailer, false);
    }

    /**
     * Relance d'une facture client échue et impayée : même envoi, avec le reste
     * dû et la date d'échéance dépassée ; le nombre de relances est gardé.
     */
    #[Route(path: '/{id}/remind', name: 'remind', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function remind(string $id, Request $request, EntityManagerInterface $em, InvoiceMailer $mailer): Response
    {
        return $this->mail($id, $request, $em, $mailer, true);
    }

    private function mail(string $id, Request $request, EntityManagerInterface $em, InvoiceMailer $mailer, bool $reminder): Response
    {
        $this->denyAccessUnlessGranted('edit_invoices', 'accounting');
        /** @var Invoice $invoice */
        $invoice = $this->findOr404($id, $request, $em);
        $data = json_decode((string) $request->getContent(), true) ?: [];

        try {
            $mailer->send($invoice, $data['to'] ?? null, (string) ($data['message'] ?? ''), $reminder, $request->getLocale());
        } catch (\DomainException $e) {
            $t = $this->getTranslator();
            $field = in_array($e->getMessage(), ['accounting.invoice.send_no_email', 'accounting.invoice.send_failed'], true) ? 'to' : 'status';

            return $this->json(['title' => $t->trans($e->getMessage(), [], 'validators'), 'violations' => [$field => [$t->trans($e->getMessage(), [], 'validators')]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $em->flush();

        return $this->json($invoice, context: ['groups' => ['summary', 'details']]);
    }
}
