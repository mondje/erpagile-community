<?php

declare(strict_types=1);

namespace App\Shared;

use App\Entity\User;

/**
 * Référence d'une personne (compte utilisateur) telle que la servent les
 * modules : identifiant, nom affiché (prénom nom, sinon identifiant) et photo
 * de profil, pour que chaque écran montre le même visage.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PersonRef
{
    /** @return array{id: string, name: string, photo: ?string}|null */
    public static function of(?User $user): ?array
    {
        if (null === $user) {
            return null;
        }

        return ['id' => (string) $user->getId(), 'name' => self::name($user), 'photo' => $user->getPhoto()];
    }

    public static function name(User $user): string
    {
        return trim($user->getFirstName().' '.$user->getLastName()) ?: (string) $user->getUsername();
    }
}
