<?php

declare(strict_types=1);

namespace App\Modules\Accounting\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\Accounting\Application\YearEndClosing;
use App\Modules\Accounting\Domain\Entity\FiscalYear;
use App\Modules\Accounting\Domain\Enum\FiscalYearStatus;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Exercices comptables : création, verrouillage des périodes déclarées et
 * clôture. Verrouiller et clôturer relèvent de l'administration du module.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/accounting/fiscal-years', name: 'accounting_fiscal_years_')]
class FiscalYearController extends ResourceController
{
    /** Valeur de la date de verrouillage avant la requête (null : inchangée). */
    private ?string $lockBefore = null;

    private bool $lockChanged = false;

    public function __construct(private readonly YearEndClosing $closing)
    {
    }

    protected static function entityClass(): string
    {
        return FiscalYear::class;
    }

    protected static function moduleCode(): string
    {
        return 'accounting';
    }

    protected static function permissionResource(): string
    {
        return 'fiscal_years';
    }

    protected static function dates(): array
    {
        return ['startDate', 'endDate', 'lockedUntil'];
    }

    protected static function readOnlyFields(): array
    {
        return ['status', 'closedAt', 'closingEntry', 'openingEntry', 'closed'];
    }

    protected static function searchFields(): array
    {
        return ['name'];
    }

    protected static function sortFields(): array
    {
        return ['startDate', 'name', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['status' => ['status']];
    }

    protected static function defaultSort(): array
    {
        return ['startDate', 'DESC'];
    }

    #[Route(path: '/{id}', name: 'update', requirements: ['id' => RouteRequirements::UUID], methods: ['PUT', 'PATCH', 'POST'])]
    public function update(string $id, Request $request, EntityManagerInterface $em): Response
    {
        /** @var FiscalYear $year */
        $year = $this->findOr404($id, $request, $em);
        $this->lockBefore = $year->getLockedUntil()?->format('Y-m-d');

        return parent::update($id, $request, $em);
    }

    protected function prepare(object $entity, array $data, EntityManagerInterface $em, bool $creating): void
    {
        /* @var FiscalYear $entity */
        $this->lockChanged = array_key_exists('lockedUntil', $data) && $entity->getLockedUntil()?->format('Y-m-d') !== ($creating ? null : $this->lockBefore);
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /** @var FiscalYear $entity */
        $errors = [];
        if (!$creating && $entity->isClosed()) {
            return ['status' => ['accounting.fiscal_year.closed_locked']];
        }
        if ($this->lockChanged && !$this->isGranted('manage_fiscal_years', 'accounting')) {
            $errors['lockedUntil'][] = 'accounting.fiscal_year.lock_permission';
        }

        $overlap = $em->createQueryBuilder()->select('COUNT(f.id)')->from(FiscalYear::class, 'f')
            ->where('f.company = :company AND f.startDate <= :end AND f.endDate >= :start AND f.id <> :id')
            ->setParameter('company', $entity->getCompany())->setParameter('start', $entity->getStartDate()->format('Y-m-d'))->setParameter('end', $entity->getEndDate()->format('Y-m-d'))->setParameter('id', $entity->getId() ?? '00000000-0000-0000-0000-000000000000')->getQuery()->getSingleScalarResult();
        if ((int) $overlap > 0) {
            $errors['startDate'][] = 'accounting.fiscal_year.overlap';
        }

        return $errors;
    }

    #[Route(path: '/{id}/close', name: 'close', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function close(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('manage_fiscal_years', 'accounting');

        return $this->transition($id, $request, $em, fn (FiscalYear $year) => $this->closing->close($year), permission: 'manage_fiscal_years');
    }

    #[Route(path: '/{id}', name: 'delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function delete(string $id, Request $request, EntityManagerInterface $em): Response
    {
        /** @var FiscalYear $year */
        $year = $this->findOr404($id, $request, $em);

        if (FiscalYearStatus::CLOSED === $year->getStatus()) {
            $message = $this->getTranslator()->trans('accounting.fiscal_year.closed_locked', [], 'validators');

            return $this->json(['title' => $message, 'violations' => ['status' => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return parent::delete($id, $request, $em);
    }
}
