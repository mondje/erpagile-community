<?php

declare(strict_types=1);

namespace App\Modules\Pos\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Core\Document\PdfRenderer;
use App\Modules\Pos\Application\CashDesk;
use App\Modules\Pos\Application\PosReceipts;
use App\Modules\Pos\Application\SessionPosting;
use App\Modules\Pos\Domain\Entity\CashMovement;
use App\Modules\Pos\Domain\Entity\CashRegister;
use App\Modules\Pos\Domain\Entity\CashSession;
use App\Modules\Pos\Domain\Enum\MovementType;
use App\Modules\Pos\Domain\Enum\SessionStatus;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Sessions de caisse : ouverture (création, fond de caisse), mouvements
 * d'espèces, fermeture avec comptage et écart, réouverture, rapport X (en
 * cours) ou Z (fermée) imprimé sur ticket, comptabilisation des ventes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/pos/sessions', name: 'pos_sessions_')]
class CashSessionController extends ResourceController
{
    protected static function entityClass(): string
    {
        return CashSession::class;
    }

    protected static function moduleCode(): string
    {
        return 'pos';
    }

    protected static function permissionResource(): string
    {
        return 'cash_sessions';
    }

    protected static function relations(): array
    {
        return ['register' => CashRegister::class];
    }

    protected static function readOnlyFields(): array
    {
        return ['number', 'status', 'openedAt', 'closedAt', 'countedCash', 'expectedCash', 'difference', 'currency', 'closedBy', 'journalReference',
            'payments', 'movements', 'cashierName', 'registerName', 'label', 'totalSales', 'totalRefunds', 'netSales', 'paymentsCount', 'cashSales',
            'cashIn', 'cashOut', 'expectedCashNow', 'byMethod', 'averageTicket'];
    }

    protected static function searchFields(): array
    {
        return ['number', 'closedBy'];
    }

    protected static function sortFields(): array
    {
        return ['openedAt', 'closedAt', 'number', 'difference', 'createdAt'];
    }

    protected static function filters(): array
    {
        return [
            'status' => ['status'], 'registerId' => ['register', 'ref'],
            'from' => ['openedAt', 'gte'], 'to' => ['openedAt', 'lte'],
        ];
    }

    protected static function defaultSort(): array
    {
        return ['openedAt', 'DESC'];
    }

    protected static function lineSpec(): ?array
    {
        return ['class' => CashMovement::class, 'parent' => 'session', 'collection' => 'movements', 'enums' => ['type' => MovementType::class], 'dates' => ['movedAt'], 'readOnly' => ['cashierName']];
    }

    protected function lineLock(object $parent): ?string
    {
        /* @var CashSession $parent */
        return $parent->isOpen() ? null : 'pos.session.not_open';
    }

    protected function recompute(object $parent, EntityManagerInterface $em): void
    {
        /** @var CashSession $parent */
        foreach ($parent->getMovements() as $movement) {
            if (null === $movement->getMovedAt()) {
                $movement->setMovedAt(new \DateTime());
            }
        }
    }

    /** `mine=true` : mes sessions ; `open=true` : sessions ouvertes. */
    protected function customizeList(QueryBuilder $qb, Request $request): void
    {
        if ('true' === $request->query->get('mine')) {
            $qb->andWhere('e.createdBy = :me')->setParameter('me', $this->getUserOrThrow());
        }
        if ('true' === $request->query->get('open')) {
            $qb->andWhere('e.status = :open')->setParameter('open', SessionStatus::OPEN);
        }
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /* @var CashSession $entity */
        if (!$creating) {
            return;
        }
        $register = $entity->getRegister();
        $entity->setStatus(SessionStatus::OPEN)->setOpenedAt(new \DateTime());
        if (!array_key_exists('openingFloat', $data) && $register) {
            $entity->setOpeningFloat($register->getDefaultFloat());
        }
        $entity->setCurrency(\App\Core\Localization\Localization::currency($entity->getCompany()));
        CashDesk::number($em, $entity);
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var CashSession $entity */
        $register = $entity->getRegister();
        if (!$creating || null === $register) {
            return [];
        }
        if (!$register->getActive()) {
            return ['registerId' => ['pos.register.inactive']];
        }
        if (null !== $register->getOpenSession()) {
            return ['registerId' => ['pos.session.already_open']];
        }

        return [];
    }

    protected function afterSave(object $entity, EntityManagerInterface $em, bool $created): void
    {
        /* @var CashSession $entity */
        $entity->getRegister()?->refreshSession();
    }

    /**
     * Session où encaisser pour l'utilisateur : celle de la caisse demandée
     * (`registerId`), la sienne, ou la seule ouverte. 204 sans session.
     */
    #[Route(path: '/current', name: 'current', methods: ['GET'], priority: 10)]
    public function current(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_cash_sessions', 'pos');
        $company = $this->listCompany($request, $em);
        $register = null;
        if ($registerId = $request->query->get('registerId')) {
            $register = \Symfony\Component\Uid\Uuid::isValid((string) $registerId) ? $em->getRepository(CashRegister::class)->find((string) $registerId) : null;
            if (!$register || ($company && $register->getCompany() !== $company)) {
                throw $this->createNotFoundException();
            }
        }
        $session = CashDesk::current($em, $company, $register, $this->getUserOrThrow());

        return null === $session ? new Response(null, Response::HTTP_NO_CONTENT) : $this->json($session, context: ['groups' => ['summary', 'details']]);
    }

    /** Fermeture : espèces comptées (`countedCash`), notes ; l'écart est calculé. */
    #[Route(path: '/{id}/close', name: 'close', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function close(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $data = $this->payload($request);
        $counted = $data['countedCash'] ?? null;
        if (!is_numeric($counted)) {
            $message = $this->getTranslator()->trans('resource.field.required', [], 'validators');

            return $this->json(['title' => $message, 'violations' => ['countedCash' => [$message]]], Response::HTTP_BAD_REQUEST);
        }
        $user = $this->getUserOrThrow();

        return $this->transition($id, $request, $em, static fn (CashSession $s): ?string => CashDesk::close($s, (float) $counted, isset($data['closingNotes']) ? (string) $data['closingNotes'] : null, $user), 'edit_cash_sessions');
    }

    #[Route(path: '/{id}/reopen', name: 'reopen', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function reopen(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, static fn (CashSession $s): ?string => CashDesk::reopen($s), 'manage_cash_sessions');
    }

    /** Écriture des ventes de la session dans le journal de caisse. */
    #[Route(path: '/{id}/post', name: 'post', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function post(string $id, Request $request, EntityManagerInterface $em, SessionPosting $posting): Response
    {
        return $this->transition($id, $request, $em, static fn (CashSession $s): ?string => $posting->post($em, $s), 'post_cash_sessions');
    }

    /** Rapport X (session ouverte) ou Z (session fermée) sur ticket. */
    #[Route(path: '/{id}/report', name: 'report', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function report(string $id, Request $request, EntityManagerInterface $em, PdfRenderer $renderer, PosReceipts $receipts): Response
    {
        $this->denyAccessUnlessGranted('view_cash_sessions', 'pos');
        /** @var CashSession $session */
        $session = $this->findOr404($id, $request, $em);

        return $renderer->receiptResponse($receipts->sessionReport($session), $session->getCompany());
    }
}
