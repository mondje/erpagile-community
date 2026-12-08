<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\Demo\PublicDemo;
use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Instance de démonstration publique : les profils partagés par tous les
 * visiteurs explorent et saisissent librement, mais ne touchent ni aux comptes
 * (mots de passe, double authentification, droits, utilisateurs), ni au
 * serveur (maintenance, modules, licences, sociétés), n'envoient aucun email
 * à une adresse saisie et ne déposent aucun fichier. L'administrateur de
 * l'exploitant n'est pas concerné.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DemoGuard implements EventSubscriberInterface
{
    /** Écritures refusées : préfixes de chemin. */
    private const BLOCKED_PREFIXES = ['/api/me/2fa', '/api/me/photo', '/api/users', '/api/companies', '/api/system/', '/api/licenses', '/api/modules/', '/api/import/run'];

    /** Envois d'emails vers une adresse saisie (relais de spam sinon). */
    private const MAIL_ENDPOINTS = [
        '#^/api/accounting/invoices/[^/]+/(send|remind)$#',
        '#^/api/campaigns/[^/]+/send$#',
        '#^/api/crm/portal-accesses/[^/]+/invite$#',
        '#^/api/quotes/[^/]+/send$#',
        '#^/api/estate/rent-calls/[^/]+/remind$#',
        '#^/api/purchase/orders/[^/]+/send$#',
    ];

    public function __construct(
        private readonly PublicDemo $demo,
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Après le pare-feu (8) : l'utilisateur est connu.
        return [KernelEvents::REQUEST => ['onRequest', 4]];
    }

    public function onRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest() || !$this->demo->enabled()) {
            return;
        }
        $request = $event->getRequest();
        if (\in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true) || !str_starts_with($request->getPathInfo(), '/api/')) {
            return;
        }
        $user = $this->security->getUser();
        if (!$user instanceof User || $user->isAdmin()) {
            return;
        }
        if (self::blocked($request->getPathInfo(), (string) $request->headers->get('Content-Type'), (string) $request->getContent())) {
            $message = $this->translator->trans('demo.forbidden', [], 'errors', $request->getLocale());
            $event->setResponse(new JsonResponse(['title' => $message, 'error' => $message], 403));
        }
    }

    public static function blocked(string $path, string $contentType, string $body): bool
    {
        foreach (self::BLOCKED_PREFIXES as $prefix) {
            if (str_starts_with($path, $prefix)) {
                return true;
            }
        }
        foreach (self::MAIL_ENDPOINTS as $pattern) {
            if (preg_match($pattern, $path)) {
                return true;
            }
        }
        // Aucun fichier déposé : envoi multipart ou image en data URI.
        if (str_contains(strtolower($contentType), 'multipart/form-data')) {
            return true;
        }

        return (bool) preg_match('#"data:[a-z]+/[a-z0-9.+-]+;base64,#i', $body);
    }
}
