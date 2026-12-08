<?php

declare(strict_types=1);

namespace App\Modules\Pos\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Document\PdfRenderer;
use App\Modules\Pos\Application\CashDesk;
use App\Modules\Pos\Application\PosReceipts;
use App\Modules\Pos\Domain\Entity\CashSession;
use App\Modules\Pos\Domain\Entity\PosPayment;
use App\Modules\Pos\Domain\Enum\PaymentKind;
use App\Modules\Pos\Domain\Enum\PaymentMethod;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Encaissements de la caisse : ventes au comptoir saisies ici (libellé et
 * montant) ou venues d'un module (restaurant, billetterie), remboursements,
 * ticket imprimé. Un encaissement ne se supprime pas : on le rembourse.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/pos/payments', name: 'pos_payments_')]
class PosPaymentController extends ResourceController
{
    protected static function entityClass(): string
    {
        return PosPayment::class;
    }

    protected static function moduleCode(): string
    {
        return 'pos';
    }

    protected static function permissionResource(): string
    {
        return 'pos_payments';
    }

    protected static function relations(): array
    {
        return ['session' => CashSession::class];
    }

    protected static function enums(): array
    {
        return ['method' => PaymentMethod::class];
    }

    protected static function readOnlyFields(): array
    {
        return ['number', 'paidAt', 'kind', 'changeGiven', 'source', 'sourceId', 'sourceNumber', 'incomeRole', 'refundOf',
            'signedAmount', 'cashierName', 'registerName', 'currency'];
    }

    protected static function searchFields(): array
    {
        return ['number', 'label', 'sourceNumber', 'reference'];
    }

    protected static function sortFields(): array
    {
        return ['paidAt', 'amount', 'number', 'createdAt'];
    }

    protected static function filters(): array
    {
        return [
            'sessionId' => ['session', 'ref'], 'method' => ['method'], 'kind' => ['kind'], 'source' => ['source'],
            'sourceId' => ['sourceId'], 'from' => ['paidAt', 'gte'], 'to' => ['paidAt', 'lte'],
        ];
    }

    protected static function defaultSort(): array
    {
        return ['paidAt', 'DESC'];
    }

    /** `registerId` : encaissements d'une caisse ; `today=true` : du jour. */
    protected function customizeList(QueryBuilder $qb, Request $request): void
    {
        if ($registerId = $request->query->get('registerId')) {
            $qb->join('e.session', 'rs')->andWhere('IDENTITY(rs.register) = :register')->setParameter('register', (string) $registerId);
        }
        if ('true' === $request->query->get('today')) {
            $qb->andWhere('e.paidAt >= :todayStart')->setParameter('todayStart', new \DateTime('today'));
        }
    }

    /**
     * Vente au comptoir : la session est celle demandée ou celle où
     * l'utilisateur encaisse ; numéro, heure et monnaie rendue sont calculés.
     */
    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /* @var PosPayment $entity */
        if (!$creating) {
            return;
        }
        if (null === $entity->getSession()) {
            $session = CashDesk::current($em, $entity->getCompany(), null, $this->getUserOrThrow());
            if ($session) {
                $entity->setSession($session);
            }
        }
        $entity->setKind(PaymentKind::SALE)->setSource('pos')->setPaidAt(new \DateTime());
        if (null !== $entity->getTendered()) {
            $entity->getMethod()->isCash()
                ? $entity->setChangeGiven(round($entity->getTendered() - $entity->getAmount(), 2))
                : $entity->setTendered(null);
        }
        if ('' === $entity->getNumber()) {
            $entity->setNumber(\App\Core\Crud\Sequence::next($em, PosPayment::class, 'number', $entity->getCompany(), 'TK'));
        }
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var PosPayment $entity */
        $session = $entity->getSession();
        if (null === $session) {
            return ['sessionId' => ['pos.session.none_open']];
        }
        if (!$session->isOpen()) {
            return ['sessionId' => ['pos.session.not_open']];
        }
        if (!$creating) {
            // Une fois encaissé, seul le libellé ou la référence se corrige.
            $original = $em->getUnitOfWork()->getOriginalEntityData($entity);
            foreach (['amount', 'method', 'tendered', 'taxAmount'] as $field) {
                if (array_key_exists($field, $original) && $entity->{'get'.ucfirst($field)}() != $original[$field]) {
                    return [$field => ['pos.payment.locked']];
                }
            }
            if (($original['session'] ?? null) !== $session) {
                return ['sessionId' => ['pos.payment.locked']];
            }
        }
        if ($entity->getMethod()->isCash() && null !== $entity->getTendered() && $entity->getTendered() + CashDesk::EPSILON < $entity->getAmount()) {
            return ['tendered' => ['pos.payment.tendered_too_low']];
        }
        if ($entity->getTaxAmount() - $entity->getAmount() > CashDesk::EPSILON) {
            return ['taxAmount' => ['pos.payment.tax_exceeds']];
        }

        return [];
    }

    /** Un encaissement ne se supprime pas : il se rembourse (trace en caisse). */
    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function delete(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_pos_payments', 'pos');
        $this->findOr404($id, $request, $em);
        $message = $this->getTranslator()->trans('pos.payment.use_refund', [], 'validators');

        return $this->json(['title' => $message, 'violations' => ['id' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /**
     * Remboursement (`amount` facultatif : tout le reste remboursable ;
     * `method`, `reason`) dans la session ouverte de l'utilisateur.
     */
    #[Route(path: '/{id}/refund', name: 'refund', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function refund(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('approve_refunds', 'pos');
        /** @var PosPayment $original */
        $original = $this->findOr404($id, $request, $em);
        $data = $this->payload($request);
        $t = $this->getTranslator();

        $method = isset($data['method']) ? PaymentMethod::tryFrom((string) $data['method']) : null;
        if (isset($data['method']) && null === $method) {
            return $this->refuse('method', $t->trans('resource.enum.invalid', ['%value%' => (string) $data['method']], 'validators'));
        }
        if (isset($data['amount']) && !is_numeric($data['amount'])) {
            return $this->refuse('amount', $t->trans('resource.field.invalid', [], 'validators'));
        }
        $session = CashDesk::current($em, $original->getCompany(), null, $this->getUserOrThrow())
            ?? ($original->getSession()?->isOpen() ? $original->getSession() : null);
        if (null === $session) {
            return $this->refuse('sessionId', $t->trans('pos.session.none_open', [], 'validators'));
        }

        $result = CashDesk::refund($em, $session, $original, isset($data['amount']) ? (float) $data['amount'] : null, $method, isset($data['reason']) ? (string) $data['reason'] : null);
        if (is_string($result)) {
            return $this->refuse('amount', $t->trans($result, [], 'validators'));
        }

        return $this->json($result, Response::HTTP_CREATED, context: ['groups' => ['summary', 'details']]);
    }

    /** Ticket de l'encaissement (ou du remboursement). */
    #[Route(path: '/{id}/receipt', name: 'receipt', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function receipt(string $id, Request $request, EntityManagerInterface $em, PdfRenderer $renderer, PosReceipts $receipts): Response
    {
        $this->denyAccessUnlessGranted('view_pos_payments', 'pos');
        /** @var PosPayment $payment */
        $payment = $this->findOr404($id, $request, $em);

        return $renderer->receiptResponse($receipts->payment($payment), $payment->getCompany());
    }

    private function refuse(string $field, string $message): Response
    {
        return $this->json(['title' => $message, 'violations' => [$field => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }
}
