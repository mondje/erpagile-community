<?php

declare(strict_types=1);

namespace App\Controller;

use App\Core\View\UiTranslator;
use App\Entity\Module;
use App\Entity\User;
use App\Repository\MenuRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Serializer\SerializerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route('/api/modules', name: 'app_menu_')]
class MenuController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MenuRepository $menuRepository,
        private readonly SerializerInterface $serializer,
        private readonly UiTranslator $ui,
        private readonly RequestStack $requests,
    ) {
    }

    /**
     * GET /api/modules/{code}/menus.
     *
     * Retourne l'arbre de menus du module identifié par {code},
     * filtré selon les droits de l'utilisateur connecté.
     *
     * Réponse example :
     * [
     *   {
     *     "code": "crm.pipeline",
     *     "label": "Pipeline",
     *     "icon": "ti-chart-pie",
     *     "route": "/crm/opportunities",
     *     "type": "top_level",
     *     "position": 0,
     *     "children": [
     *       { "code": "crm.pipeline.my", "label": "Mes opportunités", ... },
     *       { "code": "crm.pipeline.all", "label": "Toutes", ... }
     *     ]
     *   },
     *   ...
     * ]
     */
    #[Route('/{code}/menus', name: 'tree', methods: ['GET'])]
    public function tree(string $code): JsonResponse
    {
        $module = $this->em->getRepository(Module::class)
            ->findOneBy(criteria: ['code' => strtolower(string: $code), 'enabled' => true, 'installed' => true]);

        if (!$module) {
            return $this->json(data: ['message' => sprintf('Module "%s" not found or not installed.', $code)], status: Response::HTTP_NOT_FOUND);
        }

        /** @var User $user */
        $user = $this->getUser();

        if (!$user->isAdmin()) {
            $access = $user->getModuleAccess(moduleCode: $module->getCode());
            if (!$access || 'NONE' === $access->getAccessLevel()) {
                return $this->json(data: ['message' => 'Access denied to this module.'], status: 403);
            }
        }

        $menus = $this->menuRepository->findRootMenusForModule(module: $module);
        $menus = $this->menuRepository->filterForUser(menus: $menus, user: $user, moduleCode: $module->getCode());
        $data = $this->serializer->serialize(data: $menus, format: 'json', context: ['groups' => ['details']]);
        $locale = $this->requests->getCurrentRequest()?->getLocale() ?? 'fr';
        if (!str_starts_with($locale, 'fr')) {
            $data = json_encode($this->ui->tree(json_decode($data, true) ?: [], $locale), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: $data;
        }

        return new JsonResponse(data: $data, status: Response::HTTP_OK, headers: [], json: true);
    }
}
