<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class LocaleSubscriber implements EventSubscriberInterface
{
    private string $defaultLocale = 'en';

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        // Tu peux ici ajouter ta logique pour charger une langue stockée par l'utilisateur
        $preferredLanguage = $request->getPreferredLanguage(['fr', 'en']);

        $request->setLocale($preferredLanguage ?? $this->defaultLocale);
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::REQUEST => [['onKernelRequest', 20]],
        ];
    }
}
