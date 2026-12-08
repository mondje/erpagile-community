<?php

declare(strict_types=1);

namespace App\Security;

use App\Core\License\LicenseRegistry;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Lecture seule faute de licence (manquante, ou expirée après le délai de
 * grâce) : une écriture (POST, PUT, PATCH, DELETE) sur un contrôleur
 * App\Modules\{Module}\ est refusée en 402, pour tout le monde, administrateurs
 * compris. Module Premium : tout le module ; module freemium : seulement les
 * chemins d'API de ses applications premium, le reste reste gratuit. La
 * lecture et l'export restent permis : les données du client ne sont jamais
 * prises en otage.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class LicenseGuard implements EventSubscriberInterface
{
    /** @var array<string, string>|null dossier de module => code */
    private ?array $dirs = null;

    public function __construct(
        private readonly LicenseRegistry $licenses,
        private readonly TranslatorInterface $translator,
        #[Autowire('%app.modules_path%')] private readonly string $modulesPath,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Après le plancher de droits : un refus de droit reste un refus de droit.
        return [KernelEvents::CONTROLLER => ['onController', -8]];
    }

    public function onController(ControllerEvent $event): void
    {
        if ((!$event->isMainRequest() && !$event->getRequest()->attributes->getBoolean('_guarded')) || in_array($event->getRequest()->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }
        $controller = $event->getController();
        $class = is_array($controller) ? (is_object($controller[0]) ? $controller[0]::class : (string) $controller[0]) : (is_object($controller) ? $controller::class : '');
        if (!preg_match('/^App\\\\Modules\\\\([^\\\\]+)\\\\/', $class, $m)) {
            return;
        }
        $code = $this->dirs()[$m[1]] ?? null;
        if (null === $code) {
            return;
        }
        $blocked = $this->licenses->blockedWrite($code, $event->getRequest()->getPathInfo());
        if (null === $blocked) {
            return;
        }

        $status = $this->licenses->status($code);
        $locale = $event->getRequest()->getLocale();
        if (is_array($blocked)) {
            // Freemium : seule une application premium est concernée.
            $message = $this->translator->trans('license.read_only_premium_app', ['%app%' => $this->translator->trans($blocked['label'], [], 'ui', $locale)], 'validators', $locale);
        } else {
            [$key, $date] = match (true) {
                'missing' === $status['state'] && null !== $status['trialEndsAt'] => ['license.read_only_trial_ended', $status['trialEndsAt']],
                'missing' === $status['state'] => ['license.read_only_missing', ''],
                default => ['license.read_only_expired', (string) $status['graceUntil']],
            };
            $message = $this->translator->trans($key, ['%date%' => $date], 'validators', $locale);
        }
        $event->setController(static fn () => new JsonResponse(['title' => $message, 'error' => $message, 'license' => $status], 402));
    }

    /** @return array<string, string> */
    private function dirs(): array
    {
        if (null !== $this->dirs) {
            return $this->dirs;
        }
        $out = [];
        foreach (glob(rtrim($this->modulesPath, '/').'/*/module.php') ?: [] as $file) {
            $manifest = (static fn (string $f): mixed => include $f)($file);
            if (is_array($manifest) && isset($manifest['code'])) {
                $out[basename(\dirname($file))] = (string) $manifest['code'];
            }
        }

        return $this->dirs = $out;
    }
}
