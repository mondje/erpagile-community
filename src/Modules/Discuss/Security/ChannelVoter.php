<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Security;

use App\Entity\User;
use App\Modules\Discuss\Domain\Entity\Channel;
use App\Modules\Discuss\Domain\Enum\ChannelKind;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur une conversation, tenus par l'appartenance (comme Odoo
 * Discussion), pas par le niveau d'accès au module :
 *
 * - VIEW : membre, ou canal public (aperçu avant de le rejoindre) ;
 * - POST : membre d'une conversation non archivée ;
 * - JOIN : canal public non archivé ;
 * - MANAGE : propriétaire du canal, ou administrateur (canal public ou privé ;
 *   jamais les messages directs, qui n'ont pas de propriétaire) ;
 * - USE (sujet : l'utilisateur lui-même) : tout utilisateur actif discute,
 *   crée des canaux et écrit à ses collègues.
 *
 * Un administrateur ne lit pas les canaux privés ni les messages directs dont
 * il n'est pas membre.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ChannelVoter extends Voter
{
    public const VIEW = 'DISCUSS_VIEW';
    public const POST = 'DISCUSS_POST';
    public const JOIN = 'DISCUSS_JOIN';
    public const MANAGE = 'DISCUSS_MANAGE';
    public const USE = 'DISCUSS_USE';

    protected function supports(string $attribute, mixed $subject): bool
    {
        return ($subject instanceof Channel && in_array($attribute, [self::VIEW, self::POST, self::JOIN, self::MANAGE], true))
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
        /** @var Channel $subject */
        $member = $subject->memberOf($user);

        return match ($attribute) {
            self::VIEW => null !== $member || ChannelKind::PUBLIC === $subject->getKind(),
            self::POST => null !== $member && !$subject->isArchived(),
            self::JOIN => null === $member && ChannelKind::PUBLIC === $subject->getKind() && !$subject->isArchived(),
            self::MANAGE => !$subject->isDirect() && ((null !== $member && $member->isOwner()) || $user->isAdmin()),
            default => false,
        };
    }
}
