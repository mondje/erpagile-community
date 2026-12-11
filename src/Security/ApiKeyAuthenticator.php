<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\ApiKey;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Public API: `X-Api-Key: eak_…` instead of a session token (JWT). The request
 * runs as the key's user, so module floors, fine permissions, companies
 * (X-Company-ID), licences and the demo guard apply as on screen. What a key
 * may not do (read-only key, managing keys and webhooks, double authentication)
 * is enforced by ApiKeyGuard.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ApiKeyAuthenticator extends AbstractAuthenticator
{
    public const HEADER = 'X-Api-Key';
    public const ATTRIBUTE = '_api_key';

    public function __construct(private readonly EntityManagerInterface $em, private readonly TranslatorInterface $translator)
    {
    }

    public function supports(Request $request): ?bool
    {
        return $request->headers->has(self::HEADER);
    }

    public function authenticate(Request $request): Passport
    {
        $token = trim((string) $request->headers->get(self::HEADER));
        $key = str_starts_with($token, ApiKey::PREFIX) ? $this->em->getRepository(ApiKey::class)->findOneBy(['tokenHash' => ApiKey::hash($token)]) : null;
        $now = new \DateTimeImmutable();
        if (null === $key || !$key->isUsable($now) || !$key->getUser()->isActive()) {
            throw new CustomUserMessageAuthenticationException('api.key_refused');
        }
        // Last use, at most once a minute (no write on every call).
        if (null === $key->getLastUsedAt() || $key->getLastUsedAt() < $now->modify('-1 minute')) {
            $key->touch($now);
            $this->em->flush();
        }
        $request->attributes->set(self::ATTRIBUTE, $key);

        return new SelfValidatingPassport(new UserBadge($key->getUser()->getUserIdentifier(), fn () => $key->getUser()));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): ?Response
    {
        return new JsonResponse(['error' => $this->translator->trans('api.key_refused', [], 'validators', $request->getPreferredLanguage(['fr', 'en']))], 401);
    }
}
