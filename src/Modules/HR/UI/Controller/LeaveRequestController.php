<?php

declare(strict_types=1);

namespace App\Modules\HR\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\HR\Domain\Entity\Employee;
use App\Modules\HR\Domain\Entity\LeaveRequest;
use App\Modules\HR\Domain\Entity\LeaveType;
use App\Modules\HR\Domain\Enum\LeaveStatus;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Demandes de congés et leur circuit d'approbation.
 *
 * Le statut n'est jamais écrit par le formulaire : il ne change que par les
 * transitions (submit, approve, refuse, cancel, reset), chacune vérifiant l'état
 * de départ. Sans cette règle, n'importe quel utilisateur autorisé à modifier
 * une demande pouvait l'approuver en changeant un champ.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/hr/leaves', name: 'hr_leaves_')]
class LeaveRequestController extends ResourceController
{
    protected static function entityClass(): string
    {
        return LeaveRequest::class;
    }

    protected static function moduleCode(): string
    {
        return 'hr';
    }

    protected static function permissionResource(): string
    {
        return 'leaves';
    }

    protected static function relations(): array
    {
        return ['employee' => Employee::class, 'leaveType' => LeaveType::class];
    }

    protected static function dates(): array
    {
        return ['startDate', 'endDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['status', 'days', 'decidedBy', 'decidedAt'];
    }

    protected static function sortFields(): array
    {
        return ['startDate', 'endDate', 'days', 'status', 'createdAt'];
    }

    protected static function filters(): array
    {
        return [
            'status' => ['status'],
            'employeeId' => ['employee', 'ref'],
            'leaveTypeId' => ['leaveType', 'ref'],
            'from' => ['startDate', 'gte'],
            'to' => ['endDate', 'lte'],
        ];
    }

    protected static function defaultSort(): array
    {
        return ['startDate', 'DESC'];
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var LeaveRequest $entity */
        if (!$creating && LeaveStatus::DRAFT !== $entity->getStatus() && LeaveStatus::SUBMITTED !== $entity->getStatus()) {
            return;
        }

        $entity->setDays(self::workingDays($entity->getStartDate(), $entity->getEndDate(), $entity->isHalfDay()));
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var LeaveRequest $entity */
        if (!$creating && !in_array($entity->getStatus(), [LeaveStatus::DRAFT, LeaveStatus::SUBMITTED], true)) {
            return ['status' => ['hr.leave.locked']];
        }

        if ($entity->getDays() <= 0) {
            return ['endDate' => ['hr.leave.no_working_day']];
        }

        $overlap = $em->createQueryBuilder()
            ->select('COUNT(r.id)')->from(LeaveRequest::class, 'r')
            ->where('r.employee = :employee')
            ->andWhere('r.status IN (:active)')
            ->andWhere('r.startDate <= :end AND r.endDate >= :start')
            ->setParameter('employee', $entity->getEmployee())
            ->setParameter('active', [LeaveStatus::SUBMITTED, LeaveStatus::APPROVED])
            ->setParameter('start', $entity->getStartDate())
            ->setParameter('end', $entity->getEndDate());

        if ($entity->getId()) {
            $overlap->andWhere('r.id <> :self')->setParameter('self', $entity->getId());
        }

        return (int) $overlap->getQuery()->getSingleScalarResult() > 0 ? ['startDate' => ['hr.leave.overlap']] : [];
    }

    #[Route(path: '/{id}/submit', name: 'submit', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function submit(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (LeaveRequest $leave) {
            if (LeaveStatus::DRAFT !== $leave->getStatus()) {
                return 'hr.leave.invalid_transition';
            }

            // Un type sans approbation (récupération, télétravail…) est accepté d'office.
            if (!$leave->getLeaveType()?->isRequiresApproval()) {
                $leave->setStatus(LeaveStatus::APPROVED)->setDecidedAt(new \DateTime());

                return null;
            }

            $leave->setStatus(LeaveStatus::SUBMITTED);

            return null;
        });
    }

    #[Route(path: '/{id}/approve', name: 'approve', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function approve(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->decide($id, $request, $em, LeaveStatus::APPROVED);
    }

    #[Route(path: '/{id}/refuse', name: 'refuse', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function refuse(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->decide($id, $request, $em, LeaveStatus::REFUSED);
    }

    #[Route(path: '/{id}/cancel', name: 'cancel', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function cancel(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (LeaveRequest $leave) {
            if (in_array($leave->getStatus(), [LeaveStatus::REFUSED, LeaveStatus::CANCELLED], true)) {
                return 'hr.leave.invalid_transition';
            }

            $leave->setStatus(LeaveStatus::CANCELLED);

            return null;
        });
    }

    #[Route(path: '/{id}/reset', name: 'reset', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function reset(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (LeaveRequest $leave) {
            if (!in_array($leave->getStatus(), [LeaveStatus::REFUSED, LeaveStatus::CANCELLED], true)) {
                return 'hr.leave.invalid_transition';
            }

            $leave->setStatus(LeaveStatus::DRAFT)->setDecidedBy(null)->setDecidedAt(null)->setDecisionComment(null);

            return null;
        });
    }

    private function decide(string $id, Request $request, EntityManagerInterface $em, LeaveStatus $decision): Response
    {
        $this->denyAccessUnlessGranted('approve_leaves', 'hr');
        $comment = $this->payload($request)['comment'] ?? null;
        $user = $this->getUserOrThrow();

        return $this->transition($id, $request, $em, function (LeaveRequest $leave) use ($decision, $comment, $user) {
            if (LeaveStatus::SUBMITTED !== $leave->getStatus()) {
                return 'hr.leave.invalid_transition';
            }

            $leave->setStatus($decision)
                ->setDecidedBy($user)
                ->setDecidedAt(new \DateTime())
                ->setDecisionComment(is_string($comment) ? $comment : null);

            return null;
        }, permission: 'approve_leaves');
    }

    /**
     * Jours ouvrés (lundi → vendredi) entre deux dates incluses. Une demande
     * d'une demi-journée compte 0,5 si elle tient sur un seul jour ouvré.
     */
    public static function workingDays(?\DateTimeInterface $start, ?\DateTimeInterface $end, bool $halfDay = false): float
    {
        if (!$start || !$end || $end < $start) {
            return 0.0;
        }

        $days = 0;
        $cursor = \DateTimeImmutable::createFromInterface($start)->setTime(0, 0);
        $last = \DateTimeImmutable::createFromInterface($end)->setTime(0, 0);

        while ($cursor <= $last) {
            if ((int) $cursor->format('N') < 6) {
                ++$days;
            }
            $cursor = $cursor->modify('+1 day');
        }

        return $halfDay && 1 === $days ? 0.5 : (float) $days;
    }

    /** Compteurs par statut pour la bande de chiffres. */
    #[Route(path: '/stats', name: 'stats', methods: ['GET'], priority: 10)]
    public function stats(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_leaves', 'hr');

        $qb = $em->createQueryBuilder()->select('r.status AS status, COUNT(r.id) AS total, SUM(r.days) AS days')->from(LeaveRequest::class, 'r')->groupBy('r.status');
        if ($company = $this->listCompany($request, $em)) {
            $qb->where('r.company = :company')->setParameter('company', $company);
        }

        $out = ['submitted' => 0, 'approved' => 0, 'approvedDays' => 0.0, 'onLeaveToday' => 0];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $status = $row['status'] instanceof LeaveStatus ? $row['status']->value : (string) $row['status'];
            if (isset($out[$status])) {
                $out[$status] = (int) $row['total'];
            }
            if ('approved' === $status) {
                $out['approvedDays'] = (float) $row['days'];
            }
        }

        $today = new \DateTime('today');
        $todayQb = $em->createQueryBuilder()->select('COUNT(r.id)')->from(LeaveRequest::class, 'r')
            ->where('r.status = :approved AND r.startDate <= :today AND r.endDate >= :today')
            ->setParameter('approved', LeaveStatus::APPROVED)->setParameter('today', $today);
        if ($company) {
            $todayQb->andWhere('r.company = :company')->setParameter('company', $company);
        }
        $out['onLeaveToday'] = (int) $todayQb->getQuery()->getSingleScalarResult();

        return $this->json($out);
    }
}
