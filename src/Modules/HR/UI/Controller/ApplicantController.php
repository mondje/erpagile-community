<?php

declare(strict_types=1);

namespace App\Modules\HR\UI\Controller;

use App\Core\Crud\ResourceController;
use App\Modules\HR\Domain\Entity\Applicant;
use App\Modules\HR\Domain\Entity\Employee;
use App\Modules\HR\Domain\Entity\JobPosition;
use App\Modules\HR\Domain\Enum\ApplicantStage;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Candidatures. L'étape se modifie depuis le formulaire ou le kanban ; l'étape
 * « embauché » passe par la transition hire, qui crée le dossier employé.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/hr/applicants', name: 'hr_applicants_')]
class ApplicantController extends ResourceController
{
    protected static function entityClass(): string
    {
        return Applicant::class;
    }

    protected static function moduleCode(): string
    {
        return 'hr';
    }

    protected static function permissionResource(): string
    {
        return 'applicants';
    }

    protected static function relations(): array
    {
        return ['jobPosition' => JobPosition::class];
    }

    protected static function enums(): array
    {
        return ['stage' => ApplicantStage::class];
    }

    protected static function dates(): array
    {
        return ['availabilityDate'];
    }

    protected static function readOnlyFields(): array
    {
        return ['employee'];
    }

    protected static function searchFields(): array
    {
        return ['firstName', 'lastName', 'email', 'source'];
    }

    protected static function sortFields(): array
    {
        return ['lastName', 'rating', 'expectedSalary', 'availabilityDate', 'createdAt'];
    }

    protected static function filters(): array
    {
        return ['stage' => ['stage'], 'jobPositionId' => ['jobPosition', 'ref']];
    }

    protected function check(object $entity, EntityManagerInterface $em, bool $creating): array
    {
        /* @var Applicant $entity */
        return ApplicantStage::HIRED === $entity->getStage() && null === $entity->getEmployee()
            ? ['stage' => ['hr.applicant.use_hire']]
            : [];
    }

    #[Route(path: '/{id}/hire', name: 'hire', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function hire(string $id, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_employees', 'hr');

        return $this->transition($id, $request, $em, function (Applicant $applicant) use ($em) {
            if (in_array($applicant->getStage(), [ApplicantStage::HIRED, ApplicantStage::REFUSED], true)) {
                return 'hr.applicant.invalid_transition';
            }

            $count = (int) $em->createQueryBuilder()->select('COUNT(e.id)')->from(Employee::class, 'e')
                ->where('e.company = :company')->setParameter('company', $applicant->getCompany())
                ->getQuery()->getSingleScalarResult();

            $job = $applicant->getJobPosition();
            $employee = (new Employee())
                ->setFirstName($applicant->getFirstName())
                ->setLastName($applicant->getLastName())
                ->setWorkEmail($applicant->getEmail())
                ->setMobilePhone($applicant->getPhone())
                ->setJobTitle($job?->getTitle())
                ->setDepartment($job?->getDepartment())
                ->setContractType($job?->getContractType() ?? \App\Modules\HR\Domain\Enum\ContractType::PERMANENT)
                ->setSalary($applicant->getExpectedSalary())
                ->setCurrency($job?->getCurrency() ?? \App\Core\Localization\Localization::currency($applicant->getCompany()))
                ->setHireDate($applicant->getAvailabilityDate() ?? new \DateTime())
                ->setEmployeeNumber(sprintf('EMP-%04d', $count + 1));
            $employee->setCompany($applicant->getCompany());
            $em->persist($employee);

            $applicant->setStage(ApplicantStage::HIRED)->setEmployee($employee);

            return null;
        });
    }

    #[Route(path: '/{id}/refuse', name: 'refuse', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function refuse(string $id, Request $request, EntityManagerInterface $em): Response
    {
        return $this->transition($id, $request, $em, function (Applicant $applicant) {
            if (ApplicantStage::HIRED === $applicant->getStage()) {
                return 'hr.applicant.invalid_transition';
            }

            $applicant->setStage(ApplicantStage::REFUSED);

            return null;
        });
    }

    /** Étapes ordonnées, pour les colonnes du kanban. */
    #[Route(path: '/stages', name: 'stages', methods: ['GET'], priority: 10)]
    public function stages(Request $request, \App\Core\View\EnumLabelResolver $labels): Response
    {
        $this->denyAccessUnlessGranted('view_applicants', 'hr');

        $out = [];
        foreach ($labels->labels('hr_applicant_stage', $request->getLocale()) as $value => $label) {
            $out[] = ['value' => $value, 'label' => $label];
        }

        return $this->json($out);
    }
}
