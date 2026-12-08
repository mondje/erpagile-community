<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Accounting\Domain\Entity\Invoice;
use App\Modules\Accounting\Domain\Entity\Journal;
use App\Modules\Accounting\Domain\Entity\Payment;
use App\Modules\Accounting\Domain\Enum\PaymentMethod;
use App\Modules\Accounting\Service\Poster;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Règlements. Un règlement est comptabilisé à sa création ; le supprimer
 * contre-passe son écriture et rouvre le solde de la facture.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/payments', name: 'accounting_payments_')]
class PaymentController extends ResourceController
{
    public function __construct(private readonly Poster $poster)
    {
    }

    protected static function entityClass(): string
    {
        return Payment::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'payments';
    }

    protected static function relations(): array
    {
        return ['invoice' => Invoice::class, 'journal' => Journal::class];
    }

    protected static function enums(): array
    {
        return ['method' => PaymentMethod::class];
    }

    protected static function dates(): array
    {
        return ['paymentDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['entry', 'companyAmount'];
    }

    protected static function searchFields(): array
    {
        return ['reference'];
    }

    protected static function sortFields(): array
    {
        return ['paymentDate', 'amount', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['invoiceId' => ['invoice', 'ref'], 'journalId' => ['journal', 'ref'], 'method' => ['method'], 'from' => ['paymentDate', 'gte'], 'to' => ['paymentDate', 'lte']];
    }

    protected static function defaultSort(): array
    {
        return ['paymentDate', 'DESC'];
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var Payment $entity */
        if ($creating && null === $entity->getPaymentDate()) {
            $entity->setPaymentDate(new \DateTime('today'));
        }
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /* @var Payment $entity */
        if (!$creating) {
            return ['amount' => ['accounting.payment.immutable']];
        }

        if (null === $entity->getInvoice() || null === $entity->getJournal()) {
            return [];
        }

        $error = $this->poster->postPayment($entity, $em);

        return $error ? ['invoice' => [$error]] : [];
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function delete(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_payments', 'accounting');

        /** @var Payment $payment */
        $payment = $this->findOr404($id, $request, $em);
        $this->poster->reversePayment($payment, $em);
        $em->remove($payment);
        $em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }
}
