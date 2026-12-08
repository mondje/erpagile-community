<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ControllerEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Plancher de droits pour toute route d'un module.
 *
 * Plusieurs contrôleurs de module (CRM notamment) ne vérifiaient aucun droit :
 * un utilisateur sans accès au CRM pouvait lister et modifier ses données. Ce
 * garde s'applique avant chaque action d'un contrôleur App\Modules\{Module}\ :
 *
 * - lecture (GET) : au moins READ sur le module, ou sur un module installé qui
 *   en dépend (un comptable lit les clients du CRM pour facturer, un
 *   gestionnaire de paie les employés des RH) ;
 * - écriture (POST, PUT, PATCH) : au moins WRITE sur le module ;
 * - suppression (DELETE) : ADMIN sur le module.
 *
 * Les contrôles fins des actions (approuver, comptabiliser…) restent en place
 * et s'ajoutent à ce plancher. Les administrateurs ne sont pas concernés.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ModuleAccessGuard implements EventSubscriberInterface
{
    private const RANK = ['NONE' => 0, 'READ' => 1, 'WRITE' => 2, 'ADMIN' => 3];

    /** @var array{dirs: array<string, string>, dependents: array<string, list<string>>, open: array<string, true>}|null */
    private ?array $map = null;

    public function __construct(
        private readonly Security $security,
        private readonly TranslatorInterface $translator,
        #[Autowire('%app.modules_path%')] private readonly string $modulesPath,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::CONTROLLER => ['onController', 0]];
    }

    public function onController(ControllerEvent $event): void
    {
        // Sous-requêtes : seules celles d'un import (`_guarded`) passent le contrôle, comme une requête de l'écran.
        if (!$event->isMainRequest() && !$event->getRequest()->attributes->getBoolean('_guarded')) {
            return;
        }
        $controller = $event->getController();
        $class = is_array($controller) ? (is_object($controller[0]) ? $controller[0]::class : (string) $controller[0]) : (is_object($controller) ? $controller::class : '');
        if (!preg_match('/^App\\\\Modules\\\\([^\\\\]+)\\\\/', $class, $m)) {
            return;
        }

        $module = $this->map()['dirs'][$m[1]] ?? null;
        $user = $this->security->getUser();
        if (null === $module || !$user instanceof User || $user->isAdmin()) {
            return;
        }
        // Module ouvert à tous (`access: all`, la discussion) : ses droits tiennent à ses propres règles.
        if (isset($this->map()['open'][$module])) {
            return;
        }

        $method = $event->getRequest()->getMethod();
        $required = match ($method) {
            'GET', 'HEAD', 'OPTIONS' => 'READ',
            'DELETE' => 'ADMIN',
            default => 'WRITE',
        };

        if ($this->level($user, $module) >= self::RANK[$required]) {
            return;
        }

        // Droits fins : un utilisateur qui lit le module et a reçu des permissions
        // ou des rôles explicites passe le plancher en écriture ; chaque action
        // d'écriture contrôle alors son droit propre (denyAccessUnlessGranted).
        $access = $user->getModuleAccess($module);
        if ('READ' !== $required && $this->level($user, $module) >= self::RANK['READ'] && $access?->hasExplicitGrants()) {
            return;
        }

        // Lecture des données de référence par un module qui en dépend.
        if ('READ' === $required) {
            foreach ($this->map()['dependents'][$module] ?? [] as $dependent) {
                if ($this->level($user, $dependent) >= self::RANK['READ']) {
                    return;
                }
            }
        }

        throw new AccessDeniedHttpException($this->translator->trans('http_error.forbidden', ['%id%' => $module], 'errors'));
    }

    private function level(User $user, string $module): int
    {
        return self::RANK[strtoupper($user->getModuleAccess($module)?->getAccessLevel() ?? 'NONE')] ?? 0;
    }

    /** @return array{dirs: array<string, string>, dependents: array<string, list<string>>, open: array<string, true>} */
    /** Module ouvert à tout utilisateur actif (`access: all` du manifeste). */
    public function isOpen(string $code): bool
    {
        return isset($this->map()['open'][$code]);
    }

    private function map(): array
    {
        if (null !== $this->map) {
            return $this->map;
        }

        $dirs = [];
        $dependencies = [];
        $open = [];
        foreach (glob(rtrim($this->modulesPath, '/').'/*/module.php') ?: [] as $file) {
            $manifest = include $file;
            if (!is_array($manifest) || !isset($manifest['code'])) {
                continue;
            }
            $code = (string) $manifest['code'];
            $dirs[basename(\dirname($file))] = $code;
            if ('all' === ($manifest['access'] ?? null)) {
                $open[$code] = true;
            }
            $dependencies[$code] = array_map(static fn ($d) => is_array($d) ? (string) $d['code'] : (string) $d, $manifest['dependencies'] ?? []);
        }

        // Dépendants transitifs : qui, directement ou non, a besoin de ce module.
        $dependents = [];
        foreach (array_keys($dependencies) as $code) {
            $stack = $dependencies[$code];
            $seen = [];
            while ($stack) {
                $dep = array_pop($stack);
                if (isset($seen[$dep])) {
                    continue;
                }
                $seen[$dep] = true;
                $dependents[$dep][] = $code;
                array_push($stack, ...($dependencies[$dep] ?? []));
            }
        }

        return $this->map = ['dirs' => $dirs, 'dependents' => $dependents, 'open' => $open];
    }
}
