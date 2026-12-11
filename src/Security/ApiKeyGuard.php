<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\ApiKey;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Limits of a request made with an API key (after the firewall):
 * - read-only key: GET, HEAD, OPTIONS only;
 * - never: managing API keys and webhooks, double authentication, own photo
 *   (a key cannot widen or hide its own access);
 * - rate: API_RATE_LIMIT requests per minute and per key (120 by default),
 *   429 with Retry-After beyond; X-RateLimit-* headers on every answer.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ApiKeyGuard implements EventSubscriberInterface
{
    private const FORBIDDEN = ['/api/system/api-keys', '/api/system/webhooks', '/api/me/2fa', '/api/me/photo'];

    public function __construct(
        private readonly TranslatorInterface $translator,
        #[Autowire(service: 'cache.app')] private readonly CacheItemPoolInterface $cache,
        #[Autowire('%env(int:default:api_rate_limit:API_RATE_LIMIT)%')] private readonly int $perMinute = 120,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => ['onRequest', 6],
            KernelEvents::RESPONSE => 'onResponse',
        ];
    }

    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();
        $key = $request->attributes->get(ApiKeyAuthenticator::ATTRIBUTE);
        if (!$event->isMainRequest() || !$key instanceof ApiKey) {
            return;
        }
        $locale = $request->getPreferredLanguage(['fr', 'en']);
        $path = $request->getPathInfo();
        foreach (self::FORBIDDEN as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $event->setResponse(new JsonResponse(['error' => $this->translator->trans('api.key_not_allowed', [], 'validators', $locale)], 403));

                return;
            }
        }
        if ($key->isReadOnly() && !in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            $event->setResponse(new JsonResponse(['error' => $this->translator->trans('api.key_read_only', [], 'validators', $locale)], 403));

            return;
        }

        if ($this->perMinute > 0) {
            $window = intdiv(time(), 60);
            $item = $this->cache->getItem('api_rate_'.$key->getId().'_'.$window);
            $count = (int) ($item->isHit() ? $item->get() : 0) + 1;
            $item->set($count)->expiresAfter(120);
            $this->cache->save($item);
            $request->attributes->set('_api_rate', [$count, ($window + 1) * 60]);
            if ($count > $this->perMinute) {
                $event->setResponse(new JsonResponse(['error' => $this->translator->trans('api.rate_limited', [], 'validators', $locale)], 429, ['Retry-After' => (string) (($window + 1) * 60 - time())]));
            }
        }
    }

    public function onResponse(ResponseEvent $event): void
    {
        $rate = $event->getRequest()->attributes->get('_api_rate');
        if (!$event->isMainRequest() || !is_array($rate)) {
            return;
        }
        $headers = $event->getResponse()->headers;
        $headers->set('X-RateLimit-Limit', (string) $this->perMinute);
        $headers->set('X-RateLimit-Remaining', (string) max(0, $this->perMinute - $rate[0]));
        $headers->set('X-RateLimit-Reset', (string) $rate[1]);
    }
}
