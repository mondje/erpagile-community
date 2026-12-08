<?php

declare(strict_types=1);

namespace App\Modules\HR\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Entity\Department;
use App\Entity\User;
use App\Modules\HR\Application\EmployeePhotos;
use App\Modules\HR\Domain\Entity\Employee;
use App\Modules\HR\Domain\Entity\LeaveRequest;
use App\Modules\HR\Domain\Enum\ContractType;
use App\Modules\HR\Domain\Enum\EmployeeStatus;
use App\Modules\HR\Domain\Enum\LeaveStatus;
use App\Routing\RouteRequirements;
use App\Shared\Enum\GenderType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/hr/employees', name: 'hr_employees_')]
class EmployeeController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Employee::class;
    }

    protected static function moduleCode(): string
    {
        return 'hr';
    }

    protected static function permissionResource(): string
    {
        return 'employees';
    }

    protected static function relations(): array
    {
        return ['department' => Department::class, 'manager' => Employee::class, 'user' => User::class];
    }

    protected static function enums(): array
    {
        return ['contractType' => ContractType::class, 'status' => EmployeeStatus::class, 'gender' => GenderType::class];
    }

    protected static function dates(): array
    {
        return ['hireDate', 'endDate', 'birthDate'];
    }

    protected static function searchFields(): array
    {
        return ['firstName', 'lastName', 'workEmail', 'jobTitle', 'employeeNumber'];
    }

    protected static function sortFields(): array
    {
        return ['lastName', 'firstName', 'employeeNumber', 'jobTitle', 'hireDate', 'createdAt'];
    }

    protected static function filters(): array
    {
        return [
            'status' => ['status'],
            'contractType' => ['contractType'],
            'departmentId' => ['department', 'ref'],
            'managerId' => ['manager', 'ref'],
        ];
    }

    protected static function defaultSort(): array
    {
        return ['lastName', 'ASC'];
    }

    protected static function readOnlyFields(): array
    {
        return ['employeeNumber'];
    }

    protected static function images(): array
    {
        return ['photo' => 'employees'];
    }

    /** La photo de la fiche suit sur le compte utilisateur relié (sauf photo choisie par la personne). */
    protected function afterSave(object $entity, EntityManagerInterface $em, bool $created): void
    {
        /* @var Employee $entity */
        // D'abord libérer la photo d'un compte qui n'est plus relié à cette fiche
        // (un chemin de photo n'appartient qu'à un compte), puis la reporter.
        EmployeePhotos::dropOrphans($em);
        if (EmployeePhotos::sync($entity)) {
            $em->flush();
        }
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /** @var Employee $entity */
        if ($creating && null === $entity->getEmployeeNumber()) {
            // Plus grand numéro EMP- de la société + 1 : compter les fiches
            // redonnait un numéro déjà pris après la suppression d'une fiche.
            $numbers = $em->createQueryBuilder()
                ->select('e.employeeNumber')->from(Employee::class, 'e')
                ->where('e.company = :company')->setParameter('company', $entity->getCompany())
                ->andWhere('e.employeeNumber LIKE :prefix')->setParameter('prefix', 'EMP-%')
                ->getQuery()->getSingleColumnResult();
            $last = 0;
            foreach ($numbers as $number) {
                if (preg_match('/^EMP-(\d+)$/', (string) $number, $m)) {
                    $last = max($last, (int) $m[1]);
                }
            }

            $entity->setEmployeeNumber(sprintf('EMP-%04d', $last + 1));
        }
    }

    /**
     * Solde de congés de l'année : droits annuels moins les jours approuvés
     * (ou en attente) des types qui décomptent du solde.
     */
    #[Route(path: '/{id}/leave-balance', name: 'leave_balance', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function leaveBalance(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_employees', 'hr');

        /** @var Employee $employee */
        $employee = $this->findOr404($id, $request, $em);
        $year = (int) ($request->query->get('year') ?: date('Y'));

        $rows = $em->createQueryBuilder()
            ->select('r.status AS status, SUM(r.days) AS days')
            ->from(LeaveRequest::class, 'r')
            ->join('r.leaveType', 't')
            ->where('r.employee = :employee')
            ->andWhere('t.deductsFromBalance = true')
            ->andWhere('r.startDate BETWEEN :from AND :to')
            ->andWhere('r.status IN (:statuses)')
            ->setParameter('employee', $employee)
            ->setParameter('from', new \DateTime($year.'-01-01'))
            ->setParameter('to', new \DateTime($year.'-12-31'))
            ->setParameter('statuses', [LeaveStatus::APPROVED, LeaveStatus::SUBMITTED])
            ->groupBy('r.status')
            ->getQuery()->getArrayResult();

        $taken = 0.0;
        $pending = 0.0;
        foreach ($rows as $row) {
            $status = $row['status'] instanceof LeaveStatus ? $row['status'] : LeaveStatus::from((string) $row['status']);
            LeaveStatus::APPROVED === $status ? $taken += (float) $row['days'] : $pending += (float) $row['days'];
        }

        return $this->json([
            'year' => $year,
            'allowance' => $employee->getAnnualLeaveDays(),
            'taken' => $taken,
            'pending' => $pending,
            'remaining' => $employee->getAnnualLeaveDays() - $taken - $pending,
        ]);
    }

    /** Chiffres clés de l'effectif, pour la bande au-dessus de la liste. */
    #[Route(path: '/stats', name: 'stats', methods: ['GET'], priority: 10)]
    public function stats(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_employees', 'hr');

        $qb = $em->createQueryBuilder()->select('e.status AS status, COUNT(e.id) AS total')->from(Employee::class, 'e')->groupBy('e.status');
        if ($company = $this->listCompany($request, $em)) {
            $qb->where('e.company = :company')->setParameter('company', $company);
        }

        $byStatus = [];
        foreach ($qb->getQuery()->getArrayResult() as $row) {
            $status = $row['status'] instanceof EmployeeStatus ? $row['status']->value : (string) $row['status'];
            $byStatus[$status] = (int) $row['total'];
        }

        $since = new \DateTime('first day of january this year');
        $hires = (clone $qb)->resetDQLPart('groupBy')->select('COUNT(e.id)')->andWhere('e.hireDate >= :since')->setParameter('since', $since)->getQuery()->getSingleScalarResult();

        return $this->json([
            'total' => array_sum($byStatus),
            'active' => $byStatus['active'] ?? 0,
            'onLeave' => $byStatus['on_leave'] ?? 0,
            'hiredThisYear' => (int) $hires,
        ]);
    }

    /**
     * Organigramme : employés de la société, hors départs (statut « sorti » ou date de fin de contrat passée), chacun
     * avec son manager. Le frontend en tire l'arbre. Sans manager présent dans
     * la vue, l'employé est rattaché au responsable de son département (compte
     * utilisateur manager du département relié à un employé), sinon il devient
     * une racine ; une boucle de managers aussi.
     */
    #[Route(path: '/org-chart', name: 'org_chart', methods: ['GET'], priority: 10)]
    public function orgChart(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_employees', 'hr');

        $qb = $em->createQueryBuilder()->select('e', 'd', 'm')->from(Employee::class, 'e')
            ->leftJoin('e.department', 'd')->leftJoin('e.manager', 'm')
            ->leftJoin('e.user', 'u')->addSelect('u')
            ->where('e.status <> :gone')->setParameter('gone', EmployeeStatus::TERMINATED)
            // Contrat terminé (date de sortie passée) : plus dans l'effectif.
            ->andWhere('e.endDate IS NULL OR e.endDate >= :today')->setParameter('today', new \DateTimeImmutable('today'))
            ->orderBy('e.lastName', 'ASC')->addOrderBy('e.firstName', 'ASC');
        if ($company = $this->listCompany($request, $em)) {
            $qb->andWhere('e.company = :company')->setParameter('company', $company);
        }
        if ($department = $request->query->get('departmentId')) {
            $qb->andWhere('d.id = :department')->setParameter('department', (string) $department);
        }
        /** @var list<Employee> $employees */
        $employees = $qb->getQuery()->getResult();

        // Responsable d'un département : l'employé relié au compte utilisateur
        // désigné comme manager du département.
        $ids = [];
        $byUser = [];
        foreach ($employees as $employee) {
            $ids[(string) $employee->getId()] = true;
            if (null !== $employee->getUser()) {
                $byUser[(string) $employee->getUser()->getId()] = (string) $employee->getId();
            }
        }
        $headOf = static function (Employee $employee) use ($byUser): ?string {
            $department = $employee->getDepartment();

            return null === $department ? null : ($byUser[(string) $department->getManager()->getId()] ?? null);
        };

        $nodes = [];
        foreach ($employees as $employee) {
            $id = (string) $employee->getId();
            $managerId = null === $employee->getManager() ? null : (string) $employee->getManager()->getId();
            // Manager absent de la vue (parti, autre société, filtre) : à défaut,
            // le responsable du département, sinon une racine.
            if (null === $managerId || !isset($ids[$managerId])) {
                $head = $headOf($employee);
                $managerId = null !== $head && $head !== $id ? $head : null;
            }
            $nodes[] = [
                'id' => $id,
                'name' => $employee->getFullName(),
                'jobTitle' => $employee->getJobTitle(),
                'photo' => $employee->getPhoto(),
                'status' => $employee->getStatus()->value,
                'employeeNumber' => $employee->getEmployeeNumber(),
                'email' => $employee->getWorkEmail(),
                'phone' => $employee->getWorkPhone() ?? $employee->getMobilePhone(),
                'department' => null === $employee->getDepartment() ? null : ['id' => (string) $employee->getDepartment()->getId(), 'name' => $employee->getDepartment()->getName()],
                'departmentHead' => $headOf($employee) === $id,
                'managerId' => $managerId,
            ];
        }

        return $this->json(['nodes' => self::breakCycles($nodes)]);
    }

    /**
     * Une boucle de managers (A → B → A) rendrait l'arbre infini : le premier
     * employé de la boucle devient une racine.
     *
     * @param list<array<string, mixed>> $nodes
     *
     * @return list<array<string, mixed>>
     */
    private static function breakCycles(array $nodes): array
    {
        $parent = array_column($nodes, 'managerId', 'id');
        foreach (array_keys($parent) as $start) {
            $seen = [];
            $current = $start;
            while (null !== $current && null !== ($parent[$current] ?? null)) {
                if (isset($seen[$current])) {
                    $parent[$current] = null;
                    break;
                }
                $seen[$current] = true;
                $current = $parent[$current];
            }
        }
        foreach ($nodes as $i => $node) {
            $nodes[$i]['managerId'] = $parent[$node['id']] ?? null;
        }

        return $nodes;
    }
}
