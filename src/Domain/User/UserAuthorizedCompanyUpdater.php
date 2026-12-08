<?php

namespace App\Domain\User;

use App\Entity\Company;
use App\Entity\User;

final readonly class UserAuthorizedCompanyUpdater
{
    public function __construct(
        private UserCompanyConsistencyValidator $consistencyValidator,
    ) {
    }

    /**
     * @param iterable<Company> $newAuthorizedCompanies
     */
    public function update(User $user, iterable $newAuthorizedCompanies): void
    {
        $newAuthorizedCompanies = is_array($newAuthorizedCompanies)
            ? $newAuthorizedCompanies
            : iterator_to_array($newAuthorizedCompanies);

        // Fail fast if removing company still used by departments
        $this->consistencyValidator
            ->assertNoDepartmentsForRemovedCompanies($user, $newAuthorizedCompanies);

        $user->setAuthorizedCompanies($newAuthorizedCompanies);

        // Double check invariant
        $this->consistencyValidator
            ->assertDepartmentsBelongToAuthorizedCompanies($user);
    }
}
