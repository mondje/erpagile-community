<?php

declare(strict_types=1);

namespace App\Modules\HR\Application;

use App\Modules\HR\Domain\Entity\Employee;
use Doctrine\ORM\EntityManagerInterface;

/**
 * La photo d'une fiche d'employé devient celle du compte utilisateur qui lui
 * est relié, tant que la personne n'a pas choisi la sienne : la Discussion,
 * le fil d'activité, l'Agenda et les modules montrent alors le même visage
 * que le trombinoscope.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class EmployeePhotos
{
    /** Reporte la photo de l'employé sur son compte (sans écrire en base). */
    public static function sync(Employee $employee): bool
    {
        $user = $employee->getUser();
        if (null === $user || (null !== $user->getProfilePicture() && !$user->hasEmployeePhoto())) {
            return false;
        }
        if ($user->getProfilePicture() === $employee->getPhoto()) {
            return false;
        }
        // Une fiche sans photo ne retire que la photo qu'elle avait donnée.
        if (null === $employee->getPhoto() && null !== $user->getProfilePicture()) {
            $user->setProfilePicture(null);

            return true;
        }
        if (null === $employee->getPhoto()) {
            return false;
        }
        $user->setProfilePicture($employee->getPhoto());

        return true;
    }

    /**
     * Comptes dont la photo venait d'une fiche qui ne la porte plus (photo
     * changée, retirée, ou fiche reliée à un autre compte) : photo retirée,
     * jamais un lien vers un fichier effacé.
     */
    public static function dropOrphans(EntityManagerInterface $em): void
    {
        $em->getConnection()->executeStatement(
            "UPDATE users SET profile_picture = NULL WHERE profile_picture LIKE '/uploads/employees/%'
               AND NOT EXISTS (SELECT 1 FROM hr_employees e WHERE e.photo = users.profile_picture AND e.user_id = users.id)",
        );
    }

    /** Reprise : toutes les fiches reliées à un compte. */
    public static function syncAll(EntityManagerInterface $em): void
    {
        self::dropOrphans($em);
        $changed = false;
        foreach ($em->getRepository(Employee::class)->createQueryBuilder('e')->where('e.user IS NOT NULL AND e.photo IS NOT NULL')->getQuery()->toIterable() as $employee) {
            $changed = self::sync($employee) || $changed;
        }
        if ($changed) {
            $em->flush();
        }
    }
}
