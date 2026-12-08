<?php

declare(strict_types=1);

namespace App\Security;

use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException;
use Symfony\Component\Security\Core\Exception\TooManyLoginAttemptsAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\JsonLoginAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;
use Symfony\Component\Security\Http\Event\LoginFailureEvent;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Limite les tentatives de connexion : au-delà de 5 échecs pour un même
 * identifiant depuis une même adresse, ou de 20 échecs depuis une adresse,
 * la connexion est refusée (HTTP 429) pendant 15 minutes. Une connexion
 * réussie remet le compteur de l'identifiant à zéro.
 *
 * Les compteurs vivent dans le cache applicatif : aucune dépendance de plus,
 * et un redémarrage ne fait que les remettre à zéro.
 *
 * Les refus (compte désactivé, trop de tentatives) reçoivent ici une réponse
 * explicite et traduite, au lieu du 401 générique « identifiants invalides ».
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class LoginThrottleSubscriber implements EventSubscriberInterface
{
    public const PER_IDENTIFIER = 5;
    public const PER_IP = 20;
    public const WINDOW_SECONDS = 900;

    public function __construct(
        private readonly CacheItemPoolInterface $cache,
        private readonly TranslatorInterface $translator,
        private readonly RequestStack $requests,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Avant la vérification du mot de passe : un compte bloqué ne doit
            // pas servir d'oracle sur la validité du mot de passe.
            CheckPassportEvent::class => ['onCheckPassport', 2080],
            LoginFailureEvent::class => 'onFailure',
            LoginSuccessEvent::class => 'onSuccess',
        ];
    }

    public function onCheckPassport(CheckPassportEvent $event): void
    {
        // Seule la connexion par mot de passe est limitée ; les requêtes
        // authentifiées par jeton passent aussi par cet événement.
        if (!$event->getAuthenticator() instanceof JsonLoginAuthenticator) {
            return;
        }
        $passport = $event->getPassport();
        $identifier = $passport->hasBadge(UserBadge::class) ? $passport->getBadge(UserBadge::class)->getUserIdentifier() : '';

        if ($this->count($this->identifierKey($identifier)) >= self::PER_IDENTIFIER || $this->count($this->ipKey()) >= self::PER_IP) {
            throw new TooManyLoginAttemptsAuthenticationException((int) ceil(self::WINDOW_SECONDS / 60));
        }
    }

    public function onFailure(LoginFailureEvent $event): void
    {
        if (!$event->getAuthenticator() instanceof JsonLoginAuthenticator) {
            return;
        }
        $exception = $event->getException();

        if ($exception instanceof TooManyLoginAttemptsAuthenticationException) {
            $event->setResponse($this->error(Response::HTTP_TOO_MANY_REQUESTS, 'too_many_attempts', ['%minutes%' => (int) ceil(self::WINDOW_SECONDS / 60)]));

            return;
        }

        $payload = json_decode((string) $event->getRequest()->getContent(), true);
        $this->increment($this->identifierKey(is_array($payload) ? (string) ($payload['email'] ?? '') : ''));
        $this->increment($this->ipKey());

        if ($exception instanceof CustomUserMessageAccountStatusException || $exception->getPrevious() instanceof CustomUserMessageAccountStatusException) {
            $event->setResponse($this->error(Response::HTTP_FORBIDDEN, UserChecker::DISABLED));
        }
    }

    public function onSuccess(LoginSuccessEvent $event): void
    {
        if (!$event->getAuthenticator() instanceof JsonLoginAuthenticator) {
            return;
        }
        $this->cache->deleteItem($this->identifierKey($event->getUser()->getUserIdentifier()));
    }

    private function error(int $status, string $key, array $params = []): JsonResponse
    {
        return new JsonResponse([
            'code' => $status,
            'error' => $key,
            'message' => $this->translator->trans('security.'.$key, $params, 'errors'),
        ], $status);
    }

    private function count(string $key): int
    {
        $item = $this->cache->getItem($key);

        return $item->isHit() ? (int) $item->get() : 0;
    }

    private function increment(string $key): void
    {
        $item = $this->cache->getItem($key);
        $item->set(($item->isHit() ? (int) $item->get() : 0) + 1);
        $item->expiresAfter(self::WINDOW_SECONDS);
        $this->cache->save($item);
    }

    private function identifierKey(string $identifier): string
    {
        return 'login_fail_'.hash('sha256', mb_strtolower(trim($identifier)).'|'.$this->ip());
    }

    private function ipKey(): string
    {
        return 'login_fail_ip_'.hash('sha256', $this->ip());
    }

    private function ip(): string
    {
        return (string) ($this->requests->getCurrentRequest()?->getClientIp() ?? 'cli');
    }
}
