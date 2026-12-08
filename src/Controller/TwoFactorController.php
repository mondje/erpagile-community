<?php

declare(strict_types=1);

namespace App\Controller;

use App\Audit\AuditTrail;
use App\Core\Document\QrCode;
use App\Entity\User;
use App\Security\TwoFactor\TwoFactor;
use App\Shared\Enum\AuditAction;
use Lexik\Bundle\JWTAuthenticationBundle\Security\Http\Authentication\AuthenticationSuccessHandler;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Double authentification : second temps de la connexion (public, défi reçu
 * après le mot de passe), réglage par chacun de son compte, et exigence pour
 * les administrateurs (réglage d'instance).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class TwoFactorController extends AbstractController
{
    public function __construct(private readonly TwoFactor $twoFactor)
    {
    }

    /** Code de l'application (ou de secours) contre le jeton JWT. */
    #[Route(path: '/api/login/2fa', name: 'login_two_factor', methods: ['POST'])]
    public function login(Request $request, #[Autowire(service: 'lexik_jwt_authentication.handler.authentication_success')] AuthenticationSuccessHandler $jwt): Response
    {
        $data = $this->body($request);
        $result = $this->twoFactor->resolveChallenge((string) ($data['challenge'] ?? ''), (string) ($data['code'] ?? ''));
        if (!$result instanceof User) {
            return $this->refuse('code', 'two_factor.'.$result, 'locked' === $result ? Response::HTTP_TOO_MANY_REQUESTS : Response::HTTP_UNAUTHORIZED);
        }

        return $jwt->handleAuthenticationSuccess($result);
    }

    #[Route(path: '/api/me/2fa', name: 'me_two_factor', methods: ['GET'])]
    public function status(): Response
    {
        $me = $this->getUserOrThrow();

        return $this->json([
            'enabled' => $me->isTwoFactorEnabled(),
            'enabledAt' => $me->getTwoFactorEnabledAt()?->format(\DATE_ATOM),
            'recoveryLeft' => count($me->getRecoveryCodeHashes()),
            'required' => $this->twoFactor->mustSetup($me) || ($me->isAdmin() && $this->twoFactor->requiredForAdmins()),
        ]);
    }

    /** Nouveau secret proposé, avec son QR code : à confirmer par un premier code. */
    #[Route(path: '/api/me/2fa/setup', name: 'me_two_factor_setup', methods: ['POST'])]
    public function setup(): Response
    {
        $me = $this->getUserOrThrow();
        if ($me->isTwoFactorEnabled()) {
            return $this->refuse('code', 'two_factor.already_enabled', Response::HTTP_CONFLICT);
        }
        $setup = $this->twoFactor->beginSetup($me);

        return $this->json($setup + ['qr' => QrCode::encode($setup['uri'], QrCode::ECC_MEDIUM)->toDataUri(), 'issuer' => TwoFactor::ISSUER, 'account' => $me->getEmail()]);
    }

    #[Route(path: '/api/me/2fa/enable', name: 'me_two_factor_enable', methods: ['POST'])]
    public function enable(Request $request, AuditTrail $audit): Response
    {
        $me = $this->getUserOrThrow();
        $codes = $this->twoFactor->confirmSetup($me, (string) ($this->body($request)['code'] ?? ''));
        if (null === $codes) {
            return $this->refuse('code', 'two_factor.invalid', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $audit->record(AuditAction::UPDATE->value, 'user', (string) $me->getId(), $me->getEmail(), ['twoFactor' => [false, true]]);

        return $this->json(['enabled' => true, 'recoveryCodes' => $codes]);
    }

    /** Désactivation : mot de passe du compte exigé. */
    #[Route(path: '/api/me/2fa/disable', name: 'me_two_factor_disable', methods: ['POST'])]
    public function disable(Request $request, UserPasswordHasherInterface $hasher, AuditTrail $audit): Response
    {
        $me = $this->getUserOrThrow();
        if (!$hasher->isPasswordValid($me, (string) ($this->body($request)['password'] ?? ''))) {
            return $this->refuse('password', 'two_factor.wrong_password', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        if ($me->isAdmin() && $this->twoFactor->requiredForAdmins()) {
            return $this->refuse('password', 'two_factor.required_for_admins', Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $this->twoFactor->disable($me);
        $audit->record(AuditAction::UPDATE->value, 'user', (string) $me->getId(), $me->getEmail(), ['twoFactor' => [true, false]]);

        return $this->json(['enabled' => false]);
    }

    /** Nouveaux codes de secours : un code de l'application est exigé. */
    #[Route(path: '/api/me/2fa/recovery-codes', name: 'me_two_factor_recovery', methods: ['POST'])]
    public function recovery(Request $request): Response
    {
        $me = $this->getUserOrThrow();
        if (!$this->twoFactor->verify($me, (string) ($this->body($request)['code'] ?? ''))) {
            return $this->refuse('code', 'two_factor.invalid', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return $this->json(['recoveryCodes' => $this->twoFactor->regenerateRecovery($me)]);
    }

    #[Route(path: '/api/system/security', name: 'system_security', methods: ['GET'])]
    public function settings(): Response
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');

        return $this->json(['requireTwoFactorAdmins' => $this->twoFactor->requiredForAdmins()]);
    }

    #[Route(path: '/api/system/security', name: 'system_security_update', methods: ['PUT', 'PATCH'])]
    public function updateSettings(Request $request, AuditTrail $audit): Response
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');
        $data = $this->body($request);
        if (array_key_exists('requireTwoFactorAdmins', $data)) {
            $before = $this->twoFactor->requiredForAdmins();
            $this->twoFactor->setRequiredForAdmins((bool) $data['requireTwoFactorAdmins']);
            $audit->record(AuditAction::MAINTENANCE->value, 'security', 'require_2fa_admins', 'requireTwoFactorAdmins', ['requireTwoFactorAdmins' => [$before, (bool) $data['requireTwoFactorAdmins']]]);
        }

        return $this->settings();
    }

    /** @return array<string, mixed> */
    private function body(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return is_array($data) ? $data : [];
    }

    private function refuse(string $field, string $key, int $status): Response
    {
        $message = $this->getTranslator()->trans($key, [], 'errors');

        return $this->json(['title' => $message, 'violations' => [$field => [$message]]], $status);
    }
}
