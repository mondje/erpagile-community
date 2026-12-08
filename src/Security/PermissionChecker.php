<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Utility service to check permissions from any service.
 * Prefer denyAccessUnlessGranted() in controllers (via Voter).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class PermissionChecker
{
    public function __construct(
        private readonly TokenStorageInterface $tokenStorage,
    ) {
    }

    public function can(string $permission, ?string $moduleCode = null): bool
    {
        $user = $this->getUser();
        if (!$user instanceof User) {
            return false;
        }

        // Pseudo-module « system » : le socle de l'interface. Lire la liste des
        // modules, des applications et des vues est ouvert à tout utilisateur
        // connecté — chaque réponse est ensuite filtrée selon ses droits ; sans
        // cela, seul un administrateur pouvait utiliser l'application.
        // Installer ou retirer un module reste réservé aux administrateurs.
        if ('system' === $moduleCode) {
            return str_starts_with($permission, 'read_') ? $user->isActive() : $user->isAdmin();
        }

        return $user->hasPermission($permission, $moduleCode);
    }

    /**
     * Verifies that a user reaches the minimum access level on a module.
     */
    public function hasAccessLevel(string $moduleCode, string $requiredLevel): bool
    {
        $user = $this->getUser();

        if (!$user instanceof User) {
            return false;
        }

        $access = $user->getModuleAccess($moduleCode);

        return $access?->hasAtLeastAccessLevel($requiredLevel) ?? false;
    }

    private function getUser(): mixed
    {
        return $this->tokenStorage->getToken()?->getUser();
    }
}
