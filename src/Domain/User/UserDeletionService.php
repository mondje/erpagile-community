<?php

namespace App\Domain\User;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

final class UserDeletionService
{
    public function delete(User $user, EntityManagerInterface $em): void
    {
        foreach ($user->getDepartments() as $department) {
            $department->decrementEmployeesCount();
        }

        $em->remove($user);
    }
}
