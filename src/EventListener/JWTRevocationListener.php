<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTDecodedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Un changement de mot de passe ferme les sessions ouvertes avant lui : un
 * jeton JWT émis avant `passwordChangedAt` est refusé. Sans cela, un jeton
 * volé restait valable jusqu'à son échéance (24 h) même après que la victime
 * a changé son mot de passe.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsEventListener(event: Events::JWT_DECODED)]
final class JWTRevocationListener
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    public function __invoke(JWTDecodedEvent $event): void
    {
        $payload = $event->getPayload();
        $issuedAt = (int) ($payload['iat'] ?? 0);
        $identifier = (string) ($payload['username'] ?? $payload['email'] ?? '');
        if ('' === $identifier) {
            return;
        }

        $user = $this->em->getRepository(User::class)->findOneBy(['email' => $identifier]);
        $changed = $user instanceof User ? $user->getPasswordChangedAt() : null;

        // iat est à la seconde près : un jeton émis dans la même seconde que le
        // changement (connexion juste après la réinitialisation) reste valable.
        if (null !== $changed && $issuedAt < $changed->getTimestamp()) {
            $event->markAsInvalid();
        }
    }
}
