<?php

namespace App\Domain\User;

use App\Entity\Department;
use App\Entity\User;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class UserDepartmentAssigner
{
    public function __construct(
        private TranslatorInterface $translator,
        private UserCompanyConsistencyValidator $consistencyValidator,
    ) {
    }

    /**
     * @param iterable<Department> $newDepartments
     */
    public function assign(User $user, iterable $newDepartments): void
    {
        $currentDepartments = $user->getDepartmentsArray();
        $newDepartments = is_array($newDepartments)
            ? $newDepartments
            : iterator_to_array($newDepartments);

        // -----------------------------------------
        // 1. Strict validation
        // -----------------------------------------
        foreach ($newDepartments as $department) {
            $company = $department->getCompany();

            if (null === $company) {
                throw new BadRequestHttpException($this->translator->trans('department.company_missing', [], 'validators'));
            }

            if (!$user->getAuthorizedCompanies()->contains($company)) {
                throw new BadRequestHttpException($this->translator->trans('user.department_company_not_authorized', ['%department%' => $department->getName(), '%company%' => $company->getName()], 'validators'));
            }
        }

        // -----------------------------------------
        // 2. Compute deltas
        // -----------------------------------------
        $departmentsToAdd = array_udiff(
            $newDepartments,
            $currentDepartments,
            fn (Department $a, Department $b) => strcmp($a->getId(), $b->getId())
        );

        $departmentsToRemove = array_udiff(
            $currentDepartments,
            $newDepartments,
            fn (Department $a, Department $b) => strcmp($a->getId(), $b->getId())
        );

        // -----------------------------------------
        // 3. Update counters
        // -----------------------------------------
        foreach ($departmentsToAdd as $department) {
            $department->incrementEmployeesCount();
        }

        foreach ($departmentsToRemove as $department) {
            $department->decrementEmployeesCount();
        }

        // -----------------------------------------
        // 4. Apply new state
        // -----------------------------------------
        $user->setDepartments($newDepartments);

        // -----------------------------------------
        // 5. Final consistency assertion
        // -----------------------------------------
        $this->consistencyValidator
            ->assertDepartmentsBelongToAuthorizedCompanies($user);
    }
}
