<?php

declare(strict_types=1);

namespace App\Security\TwoFactor;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;

/**
 * Connexion réussie (mot de passe) : sans double authentification, le jeton
 * JWT habituel ; avec, un défi `{twoFactorRequired, challenge}` à compléter
 * par `POST /api/login/2fa`. Aucun jeton n'est délivré avant le code.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class TwoFactorLoginHandler implements AuthenticationSuccessHandlerInterface
{
    public function __construct(
        #[Autowire(service: 'lexik_jwt_authentication.handler.authentication_success')] private readonly AuthenticationSuccessHandlerInterface $jwt,
        private readonly TwoFactor $twoFactor,
    ) {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): Response
    {
        $user = $token->getUser();
        if ($user instanceof User && $user->isTwoFactorEnabled()) {
            return new JsonResponse(['twoFactorRequired' => true, 'challenge' => $this->twoFactor->createChallenge($user)]);
        }

        return $this->jwt->onAuthenticationSuccess($request, $token);
    }
}
