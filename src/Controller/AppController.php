<?php

namespace App\Controller;

use App\Core\View\UiTranslator;
use App\Entity\Module;
use App\Entity\ModuleApp;
use App\Security\ModuleAccessGuard;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Controller for apps (launcher items) across all modules.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/apps', name: 'app_apps_')]
class AppController extends AbstractController
{
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em, UiTranslator $ui, ModuleAccessGuard $access): Response
    {
        $locale = $request->getLocale();
        $this->denyAccessUnlessGranted(attribute: 'read_module', subject: 'system');

        $user = $this->getUserOrThrow();

        // Get all installed and enabled modules that the user has access to
        $modules = $em->getRepository(Module::class)->findBy([
            'installed' => true,
            'enabled' => true,
        ]);

        // Un module ouvert à tous (manifeste « access: all », la Discussion) n'a pas de droits à attribuer.
        $accessibleModules = array_filter($modules, function (Module $module) use ($user, $access) {
            return $user->isAdmin() || $access->isOpen($module->getCode()) || null !== $user->getModuleAccess($module->getCode());
        });

        // Collect apps from accessible modules
        $apps = [];
        /** @var Module $module */
        foreach ($accessibleModules as $module) {
            /** @var ModuleApp[] $moduleApps */
            $moduleApps = $module->getApps()->filter(fn (ModuleApp $app) => $app->isEnabled())->toArray();

            // Filter apps by permissions
            $accessibleApps = array_filter($moduleApps, function (ModuleApp $app) use ($user) {
                $requiredPermission = $app->getRequiredPermission();
                $requiredAccessLevel = $app->getRequiredAccessLevel();

                // If no restrictions, allow access
                if (!$requiredPermission && !$requiredAccessLevel) {
                    return true;
                }

                // Check permission
                if ($requiredPermission && !$this->isGranted($requiredPermission, $app->getModule()->getCode())) {
                    return false;
                }

                // Check access level - skip for admin users
                if ($requiredAccessLevel && !$user->isAdmin()) {
                    $moduleAccess = $user->getModuleAccess($app->getModule()->getCode());
                    if (!$moduleAccess || !$moduleAccess->hasAtLeastAccessLevel($requiredAccessLevel)) {
                        return false;
                    }
                }

                return true;
            });

            // Une application du lanceur ouvre sur /{module}/{resource}. Pour une
            // ressource du moteur, c'est une vue LISTE : une ressource qui n'a
            // qu'une fiche ou qu'un formulaire mènerait à une page introuvable.
            // Une route sans aucune vue est une page dédiée du frontend (guichet,
            // caisse, écran cuisine…) : elle reste au lanceur.
            $renderableResources = [];
            $describedResources = [];
            foreach ($module->getViews() as $moduleView) {
                if (!$moduleView->isEnabled() || !$moduleView->getResource()) {
                    continue;
                }
                $describedResources[$moduleView->getResource()] = true;
                if ('list' === $moduleView->getViewType()) {
                    $renderableResources[$moduleView->getResource()] = true;
                }
            }

            // Add module info to each app for frontend use
            foreach ($accessibleApps as $app) {
                // Une route d'un seul segment (/discuss) est la page propre du module.
                if (!$app->getRoute()) {
                    continue;
                }
                $resource = self::resourceFromRoute($app->getRoute());
                if (null !== $resource && isset($describedResources[$resource]) && !isset($renderableResources[$resource])) {
                    continue;
                }

                $apps[] = [
                    'id' => $app->getId(),
                    'code' => $app->getCode(),
                    'label' => $app->getLabel(),
                    'icon' => $app->getIcon(),
                    'color' => $app->getColor(),
                    'description' => $app->getDescription(),
                    'route' => $app->getRoute(),
                    'position' => $app->getPosition(),
                    'requiredPermission' => $app->getRequiredPermission(),
                    'requiredAccessLevel' => $app->getRequiredAccessLevel(),
                    'module' => [
                        'code' => $module->getCode(),
                        'name' => $ui->text($module->getName(), $locale),
                        'icon' => $module->getIcon(),
                        'description' => $module->getDescription(),
                        // Distingue l'administration de l'instance du métier :
                        // le lanceur en fait deux sections. Le drapeau existait
                        // sur l'entité sans jamais être servi.
                        'isCore' => $module->isCore(),
                    ],
                ];
            }
        }

        // Sort by position if set, otherwise by label
        usort($apps, function ($a, $b) {
            $posA = $a['position'] ?? PHP_INT_MAX;
            $posB = $b['position'] ?? PHP_INT_MAX;

            if ($posA !== $posB) {
                return $posA <=> $posB;
            }

            return strcmp($a['label'], $b['label']);
        });

        return $this->json(array_map(static fn (array $app) => $ui->tree($app, $locale), $apps), 200, [], ['groups' => ['summary']]);
    }

    /**
     * Segment de ressource d'une route d'application : /hr/employees → employees.
     * C'est la clé que le moteur frontend passe ensuite à /views/{type}?resource=….
     */
    private static function resourceFromRoute(?string $route): ?string
    {
        if (!$route) {
            return null;
        }

        $segments = array_values(array_filter(explode('/', $route)));

        return $segments[1] ?? null;
    }
}
