<?php

declare(strict_types=1);

namespace App\Modules\HR\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\HR\Domain\Entity\Employee;
use App\Modules\HR\Domain\Entity\Expense;
use App\Modules\HR\Domain\Enum\ExpenseCategory;
use App\Modules\HR\Domain\Enum\ExpenseStatus;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Notes de frais : le statut suit le circuit soumise → approuvée → payée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/hr/expenses', name: 'hr_expenses_')]
class ExpenseController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Expense::class;
    }

    protected static function moduleCode(): string
    {
        return 'hr';
    }

    protected static function permissionResource(): string
    {
        return 'expenses';
    }

    protected static function relations(): array
    {
        return ['employee' => Employee::class];
    }

    protected static function enums(): array
    {
        return ['category' => ExpenseCategory::class];
    }

    protected static function dates(): array
    {
        return ['expenseDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['status', 'decidedBy', 'decidedAt', 'paidAt'];
    }

    protected static function searchFields(): array
    {
        return ['title', 'description'];
    }

    protected static function sortFields(): array
    {
        return ['expenseDate', 'amount', 'title', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['status' => ['status'], 'category' => ['category'], 'employeeId' => ['employee', 'ref'], 'from' => ['expenseDate', 'gte'], 'to' => ['expenseDate', 'lte']];
    }

    protected static function defaultSort(): array
    {
        return ['expenseDate', 'DESC'];
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /* @var Expense $entity */
        return !$creating && !in_array($entity->getStatus(), [ExpenseStatus::DRAFT, ExpenseStatus::REFUSED], true)
            ? ['status' => ['hr.expense.locked']]
            : [];
    }

    #[Route(path: '/{id}/submit', name: 'submit', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function submit(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->move($id, $request, $em, [ExpenseStatus::DRAFT, ExpenseStatus::REFUSED], ExpenseStatus::SUBMITTED);
    }

    #[Route(path: '/{id}/approve', name: 'approve', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function approve(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('approve_expenses', 'hr');

        return $this->move($id, $request, $em, [ExpenseStatus::SUBMITTED], ExpenseStatus::APPROVED, true);
    }

    #[Route(path: '/{id}/refuse', name: 'refuse', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function refuse(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('approve_expenses', 'hr');

        return $this->move($id, $request, $em, [ExpenseStatus::SUBMITTED], ExpenseStatus::REFUSED, true);
    }

    #[Route(path: '/{id}/pay', name: 'pay', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function pay(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('approve_expenses', 'hr');

        return $this->transition($id, $request, $em, function (Expense $expense) {
            if (ExpenseStatus::APPROVED !== $expense->getStatus()) {
                return 'hr.expense.invalid_transition';
            }

            $expense->setStatus(ExpenseStatus::PAID)->setPaidAt(new \DateTime());

            return null;
        }, permission: 'approve_expenses');
    }

    /** @param list<ExpenseStatus> $from */
    private function move(string $id, Request $request, EntityManagerInterface $em, array $from, ExpenseStatus $to, bool $decision = false): Response
    {
        $user = $this->getUserOrThrow();

        return $this->transition($id, $request, $em, function (Expense $expense) use ($from, $to, $decision, $user) {
            if (!in_array($expense->getStatus(), $from, true)) {
                return 'hr.expense.invalid_transition';
            }

            $expense->setStatus($to);
            if ($decision) {
                $expense->setDecidedBy($user)->setDecidedAt(new \DateTime());
            }

            return null;
        });
    }

    #[Route(path: '/stats', name: 'stats', methods: ['GET'], priority: 10)]
    public function stats(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_expenses', 'hr');

        $qb = $em->createQueryBuilder()->select('x.status AS status, COUNT(x.id) AS total, SUM(x.amount) AS amount')->from(Expense::class, 'x')->groupBy('x.status');
        if ($company = $this->listCompany($request, $em)) {
            $qb->where('x.company = :company')->setParameter('company', $company);
        }

        $out = ['submittedCount' => 0, 'submittedAmount' => 0.0, 'approvedAmount' => 0.0, 'paidAmount' => 0.0];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $status = $row['status'] instanceof ExpenseStatus ? $row['status']->value : (string) $row['status'];
            match ($status) {
                'submitted' => [$out['submittedCount'] = (int) $row['total'], $out['submittedAmount'] = (float) $row['amount']],
                'approved' => $out['approvedAmount'] = (float) $row['amount'],
                'paid' => $out['paidAmount'] = (float) $row['amount'],
                default => null,
            };
        }

        return $this->json($out);
    }
}
