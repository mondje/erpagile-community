<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Audit\AuditTrail;
use App\Entity\User;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Http\Authenticator\JsonLoginAuthenticator;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Connexions réussies et échouées dans le journal d'audit. Seule la connexion
 * par identifiant et mot de passe est tracée, pas chaque requête porteuse d'un
 * jeton JWT.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class AuthAuditSubscriber implements EventSubscriberInterface
{
    public function __construct(private readonly AuditTrail $trail)
    {
    }

    public static function getSubscribedEvents(): array
    {
        return [LoginSuccessEvent::class => 'onSuccess', LoginFailureEvent::class => 'onFailure'];
    }

    public function onSuccess(LoginSuccessEvent $event): void
    {
        $user = $event->getUser();
        if (!$event->getAuthenticator() instanceof JsonLoginAuthenticator || !$user instanceof User) {
            return;
        }
        $this->trail->record(AuditTrail::LOGIN, 'User', $user->getId(), $user->getEmail(), null, $user->getDefaultCompany()?->getId(), $user->getEmail());
    }

    public function onFailure(LoginFailureEvent $event): void
    {
        if (!$event->getAuthenticator() instanceof JsonLoginAuthenticator) {
            return;
        }
        $payload = json_decode((string) $event->getRequest()->getContent(), true);
        $identifier = is_array($payload) ? (string) ($payload['email'] ?? $payload['username'] ?? '') : '';
        $this->trail->record(AuditTrail::LOGIN_FAILED, 'User', null, $identifier ?: null, null, null, $identifier ?: null);
    }
}
