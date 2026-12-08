<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Security;

use App\Entity\User;
use App\Modules\Agenda\Domain\Entity\Event;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits de l'agenda : tout utilisateur actif crée des événements (USE, sur
 * lui-même) ; l'organisateur (ou un administrateur) modifie et supprime ; un
 * participant répond à l'invitation.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class EventVoter extends Voter
{
    public const USE = 'AGENDA_USE';
    public const EDIT = 'AGENDA_EDIT';
    public const RESPOND = 'AGENDA_RESPOND';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return ($subject instanceof Event && in_array($attribute, [self::EDIT, self::RESPOND], true))
            || (self::USE === $attribute && $subject instanceof User);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User || !$user->isActive()) {
            return false;
        }
        if (self::USE === $attribute) {
            return $subject instanceof User && $subject->getId() === $user->getId();
        }

        /* @var Event $subject */
        return match ($attribute) {
            self::EDIT => $subject->isOrganizer($user) || $user->isAdmin(),
            self::RESPOND => null !== $subject->attendee($user),
            default => false,
        };
    }
}
