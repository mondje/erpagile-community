<?php

namespace App\Domain\User;

use App\Entity\User;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

final readonly class UserCompanyConsistencyValidator
{
    public function __construct(
        private TranslatorInterface $translator,
    ) {
    }

    public function assertDepartmentsBelongToAuthorizedCompanies(User $user): void
    {
        foreach ($user->getDepartments() as $department) {
            $company = $department->getCompany();

            if (!$user->getAuthorizedCompanies()->contains($company)) {
                throw new BadRequestHttpException($this->translator->trans('user.department_company_not_authorized', ['%department%' => $department->getName(), '%company%' => $company->getName()], 'validators'));
            }
        }
    }

    public function assertNoDepartmentsForRemovedCompanies(User $user, iterable $newAuthorizedCompanies): void
    {
        $newCompanies = is_array($newAuthorizedCompanies)
            ? $newAuthorizedCompanies
            : iterator_to_array($newAuthorizedCompanies);

        foreach ($user->getDepartments() as $department) {
            if (!in_array($department->getCompany(), $newCompanies, true)) {
                throw new BadRequestHttpException($this->translator->trans('user.company_removal_forbidden_due_to_departments', ['%company%' => $department->getCompany()->getName(), '%department%' => $department->getName()], 'validators'));
            }
        }
    }
}
