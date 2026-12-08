<?php

namespace App\Controller;

use App\Entity\Module;
use App\Entity\ModuleApp;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Controller for module apps (launcher items).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/modules/{code}/apps',
    name: 'app_module_apps_',
    requirements: ['code' => '[a-z0-9_]+']
)]
class ModuleAppController extends AbstractController
{
    #[Route(name: 'list', methods: ['GET'])]
    public function list(string $code, Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted(attribute: 'read_module', subject: 'system');

        /** @var Module|null $module */
        $module = $em->getRepository(Module::class)->findOneBy(['code' => $code, 'enabled' => true]);
        if (!$module) {
            return $this->json(['error' => 'Module not found or disabled'], 404);
        }

        $apps = $module->getApps()->filter(fn (ModuleApp $app) => $app->isEnabled());

        // Filter apps by required permission if user is not admin
        $user = $this->getUserOrThrow();
        if (!$user->isAdmin()) {
            $apps = $apps->filter(function (ModuleApp $app) use ($user) {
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

                // Check access level
                if ($requiredAccessLevel) {
                    $moduleAccess = $user->getModuleAccess($app->getModule()->getCode());
                    if (!$moduleAccess || !$moduleAccess->hasAtLeastAccessLevel($requiredAccessLevel)) {
                        return false;
                    }
                }

                return true;
            });
        }

        // Prepare data for each app
        $data = [];
        foreach ($apps as $app) {
            $data[] = [
                'id' => $app->getId(),
                'code' => $app->getCode(),
                'label' => $app->getLabel(),
                'icon' => $app->getIcon(),
                'route' => $app->getRoute(),
                'position' => $app->getPosition(),
                'requiredPermission' => $app->getRequiredPermission(),
                'requiredAccessLevel' => $app->getRequiredAccessLevel(),
            ];
        }

        // Sort by position if set, otherwise by label
        usort($data, function ($a, $b) {
            $posA = $a['position'] ?? PHP_INT_MAX;
            $posB = $b['position'] ?? PHP_INT_MAX;

            if ($posA !== $posB) {
                return $posA <=> $posB;
            }

            return strcmp($a['label'], $b['label']);
        });

        return $this->json($data, 200, [], ['groups' => ['summary']]);
    }
}
