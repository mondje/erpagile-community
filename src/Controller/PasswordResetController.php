<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Security\PasswordPolicy;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Mot de passe oublié (routes publiques, hors pare-feu JWT).
 *
 * 1. POST /system/password/forgot {email} : si le compte existe et est actif,
 *    un lien valable une heure lui est envoyé par email. La réponse est la
 *    même que le compte existe ou non (pas d'énumération des adresses).
 * 2. POST /system/password/reset {token, password} : le jeton est vérifié
 *    (empreinte, échéance), le mot de passe passe la règle de robustesse, puis
 *    remplace l'ancien ; le jeton est consommé et les sessions ouvertes avant
 *    le changement sont fermées.
 *
 * Seule l'empreinte SHA-256 du jeton est conservée : une fuite de la base ne
 * permet pas de réinitialiser un compte.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/system/password', name: 'app_password_')]
final class PasswordResetController extends AbstractController
{
    public const TOKEN_TTL = 'PT1H';
    /** Demandes de lien par adresse et par heure. */
    private const REQUESTS_PER_HOUR = 3;

    #[Route(path: '/forgot', name: 'forgot', methods: ['POST'])]
    public function forgot(
        Request $request,
        EntityManagerInterface $em,
        MailerInterface $mailer,
        CacheItemPoolInterface $cache,
        #[Autowire('%env(APP_FRONTEND_URL)%')] string $frontendUrl,
        #[Autowire('%env(MAILER_FROM)%')] string $sender,
    ): Response {
        $email = mb_strtolower(trim((string) ($this->payload($request)['email'] ?? '')));
        if ('' === $email) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => ['email' => [$this->getTranslator()->trans('user.email.required', [], 'validators')]]], 400);
        }

        $counter = $cache->getItem('password_forgot_'.hash('sha256', $email));
        $sent = $counter->isHit() ? (int) $counter->get() : 0;

        $user = $em->getRepository(User::class)->findOneBy(['email' => $email]);
        if ($user instanceof User && $user->isActive() && $sent < self::REQUESTS_PER_HOUR) {
            $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
            $user->setResetToken(hash('sha256', $token), (new \DateTimeImmutable())->add(new \DateInterval(self::TOKEN_TTL)));
            $em->flush();

            $counter->set($sent + 1)->expiresAfter(3600);
            $cache->save($counter);

            $locale = $request->getLocale();
            $link = rtrim($frontendUrl, '/').'/reset-password?token='.$token;
            try {
                $mailer->send((new TemplatedEmail())
                    ->from(Address::create($sender))
                    ->to(new Address($user->getEmail(), trim($user->getFirstName().' '.$user->getLastName())))
                    ->subject($this->getTranslator()->trans('password_reset.subject', [], 'emails', $locale))
                    ->htmlTemplate('email/password_reset.html.twig')
                    ->locale($locale)
                    ->context(['user' => $user, 'link' => $link, 'locale' => $locale, 'minutes' => 60]));
            } catch (\Throwable $e) {
                // Un serveur de messagerie indisponible ne doit pas révéler
                // l'existence du compte : on journalise et on répond pareil.
                $this->logErr($e, ['action' => 'password_forgot']);
            }
        }

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(path: '/reset', name: 'reset', methods: ['POST'])]
    public function reset(Request $request, EntityManagerInterface $em, UserPasswordHasherInterface $hasher, PasswordPolicy $policy): Response
    {
        $data = $this->payload($request);
        $token = (string) ($data['token'] ?? '');
        $password = (string) ($data['password'] ?? '');
        $t = $this->getTranslator();

        $user = '' === $token ? null : $em->getRepository(User::class)->findOneBy(['resetTokenHash' => hash('sha256', $token)]);
        if (!$user instanceof User || null === $user->getResetTokenExpiresAt() || $user->getResetTokenExpiresAt() < new \DateTimeImmutable()) {
            return $this->json(['title' => $t->trans('http_error.bad_request', [], 'errors'), 'violations' => ['token' => [$t->trans('password_reset.invalid_token', [], 'errors')]]], 400);
        }

        if ([] !== ($violations = $policy->violations($password))) {
            return $this->json(['title' => $t->trans('http_error.bad_request', [], 'errors'), 'violations' => ['password' => $violations]], 400);
        }

        $user->changePassword($hasher->hashPassword($user, $password));
        $em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    /** @return array<string, mixed> */
    private function payload(Request $request): array
    {
        $data = json_decode((string) $request->getContent(), true);

        return is_array($data) ? $data : [];
    }
}
