<?php

namespace App\Security\Voter;

use App\Security\PermissionChecker;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class PermissionVoter extends Voter
{
    public function __construct(private PermissionChecker $permissionChecker)
    {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        // attribute is the permission string (ex: "edit_employee")
        // subject can be the module as string (ex: "hr") or null
        // Les attributs de Symfony (IS_AUTHENTICATED_FULLY, ROLE_…) relèvent de ses propres voteurs :
        // les traiter comme un nom de permission refusait #[IsGranted('IS_AUTHENTICATED_FULLY')]
        // à tout non-administrateur (stratégie unanime).
        return !str_starts_with($attribute, 'IS_') && !str_starts_with($attribute, 'ROLE_') && (null === $subject || is_string($subject));
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $module = is_string($subject) ? $subject : null;

        return $this->permissionChecker->can($attribute, $module);
    }
}
