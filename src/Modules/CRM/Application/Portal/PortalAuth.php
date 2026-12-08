<?php

declare(strict_types=1);

namespace App\Modules\CRM\Application\Portal;

use App\Core\Document\EmailLogo;
use App\Core\Localization\Localization;
use App\Modules\CRM\Domain\Entity\PortalAccess;
use App\Modules\CRM\Domain\Entity\PortalToken;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Connexion au portail client, sans mot de passe : l'adresse email reçoit un
 * lien (30 minutes, à usage unique ; 7 jours pour une invitation), échangé
 * contre une session de 30 jours portée par l'en-tête `X-Portal-Token`.
 * Seules les empreintes SHA-256 des jetons sont gardées. Une demande de lien
 * répond toujours pareil : elle ne dit pas si l'adresse a un accès.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PortalAuth
{
    public const HEADER = 'X-Portal-Token';
    private const LOGIN_TTL = 'PT30M';
    private const INVITE_TTL = 'P7D';
    private const SESSION_TTL = 'P30D';
    private const REQUESTS_PER_HOUR = 5;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MailerInterface $mailer,
        private readonly TranslatorInterface $translator,
        private readonly CacheItemPoolInterface $cache,
        private readonly EmailLogo $logo,
        private readonly LoggerInterface $logger,
        #[Autowire('%env(APP_FRONTEND_URL)%')] private readonly string $frontendUrl,
        #[Autowire('%env(MAILER_FROM)%')] private readonly string $sender,
    ) {
    }

    /** Lien de connexion pour chaque accès ouvert à cette adresse (une société chacun). */
    public function requestLink(string $email, string $locale): void
    {
        $email = mb_strtolower(trim($email));
        if ('' === $email) {
            return;
        }
        $counter = $this->cache->getItem('portal_link_'.hash('sha256', $email));
        $sent = $counter->isHit() ? (int) $counter->get() : 0;
        if ($sent >= self::REQUESTS_PER_HOUR) {
            return;
        }
        $counter->set($sent + 1)->expiresAfter(3600);
        $this->cache->save($counter);

        foreach ($this->em->getRepository(PortalAccess::class)->findBy(['email' => $email, 'enabled' => true]) as $access) {
            try {
                $this->send($access, $this->issue($access, PortalToken::LOGIN, self::LOGIN_TTL), false, $locale);
            } catch (\Throwable $e) {
                // Serveur de messagerie indisponible : on journalise, la réponse ne change pas.
                $this->logger->error('Lien du portail non envoyé', ['access' => (string) $access->getId(), 'exception' => $e]);
            }
        }
    }

    /**
     * Invitation envoyée par l'entreprise.
     *
     * @throws \DomainException clé du refus
     */
    public function invite(PortalAccess $access): void
    {
        if (!$access->isEnabled()) {
            throw new \DomainException('portal.access_disabled');
        }
        $company = $access->getCompany();
        $locale = null !== $company ? Localization::language($company) : 'fr';
        try {
            $this->send($access, $this->issue($access, PortalToken::LOGIN, self::INVITE_TTL), true, $locale);
        } catch (\Throwable $e) {
            $this->logger->error('Invitation au portail non envoyée', ['access' => (string) $access->getId(), 'exception' => $e]);
            throw new \DomainException('portal.send_failed');
        }
        $access->markInvited();
        $this->em->flush();
    }

    /**
     * Lien de connexion contre une session.
     *
     * @return array{token: string, expiresAt: \DateTimeImmutable, access: PortalAccess}|null
     */
    public function exchange(string $token): ?array
    {
        $now = new \DateTimeImmutable();
        $login = $this->find($token);
        if (null === $login || !$login->isValid(PortalToken::LOGIN, $now) || !$login->getAccess()->isEnabled()) {
            return null;
        }
        $login->markUsed();
        $access = $login->getAccess()->markLoggedIn();
        $session = $this->issue($access, PortalToken::SESSION, self::SESSION_TTL);
        // Ménage : jetons échus depuis plus d'un jour.
        $this->em->createQuery('DELETE FROM '.PortalToken::class.' t WHERE t.expiresAt < :old')->setParameter('old', $now->modify('-1 day'))->execute();

        return ['token' => $session, 'expiresAt' => $now->add(new \DateInterval(self::SESSION_TTL)), 'access' => $access];
    }

    public function authenticate(Request $request): ?PortalAccess
    {
        $token = $this->find((string) $request->headers->get(self::HEADER, ''));
        if (null === $token || !$token->isValid(PortalToken::SESSION, new \DateTimeImmutable())) {
            return null;
        }
        $access = $token->getAccess();

        return $access->isEnabled() && null !== $access->getCustomer() ? $access : null;
    }

    public function logout(Request $request): void
    {
        $token = $this->find((string) $request->headers->get(self::HEADER, ''));
        if (null !== $token && PortalToken::SESSION === $token->getKind()) {
            $this->em->remove($token);
            $this->em->flush();
        }
    }

    /** Toutes les sessions d'un accès (accès fermé ou retiré). */
    public function revoke(PortalAccess $access): void
    {
        $this->em->createQuery('DELETE FROM '.PortalToken::class.' t WHERE t.access = :access')->setParameter('access', $access)->execute();
    }

    private function find(string $token): ?PortalToken
    {
        $token = trim($token);
        if (strlen($token) < 32 || strlen($token) > 128) {
            return null;
        }

        return $this->em->getRepository(PortalToken::class)->findOneBy(['tokenHash' => hash('sha256', $token)]);
    }

    private function issue(PortalAccess $access, string $kind, string $ttl): string
    {
        $token = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $this->em->persist(new PortalToken($access, $kind, hash('sha256', $token), (new \DateTimeImmutable())->add(new \DateInterval($ttl))));
        $this->em->flush();

        return $token;
    }

    private function send(PortalAccess $access, string $token, bool $invitation, string $locale): void
    {
        $company = $access->getCompany();
        $companyName = (string) $company?->getName();
        $link = rtrim($this->frontendUrl, '/').'/portal/login?token='.$token;
        $t = $this->translator;
        $email = (new TemplatedEmail())
            ->from(new Address(Address::create($this->sender)->getAddress(), $companyName))
            ->to(new Address($access->getEmail(), (string) ($access->getName() ?? $access->getCustomer()?->getName())))
            ->subject($t->trans($invitation ? 'portal.invite.subject' : 'portal.login.subject', ['%company%' => $companyName], 'emails', $locale))
            ->htmlTemplate('email/portal_link.html.twig')
            ->locale($locale)
            ->context([
                'locale' => $locale,
                'invitation' => $invitation,
                'company' => $company,
                'name' => $access->getName() ?? $access->getCustomer()?->getName(),
                'customer' => $access->getCustomer()?->getName(),
                'link' => $link,
                'hours' => $invitation ? 7 * 24 : null,
                'minutes' => $invitation ? null : 30,
            ]);
        $email->context($email->getContext() + ['logo' => $this->logo->embed($email, $company)]);
        if ($company?->getEmail()) {
            $email->replyTo($company->getEmail());
        }
        $this->mailer->send($email);
    }
}
