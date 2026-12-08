<?php

namespace App\Controller;

use App\Core\View\EnumLabelResolver;
use App\Core\View\UiTranslator;
use App\Entity\Module;
use App\Entity\ModuleView;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * Controller for module views (list, form, kanban, etc.).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/modules/{code}/views',
    name: 'app_module_views_',
    requirements: ['code' => '[a-z0-9_]+']
)]
class ModuleViewController extends AbstractController
{
    public function __construct(private readonly UiTranslator $ui)
    {
    }

    #[Route(name: 'list', methods: ['GET'])]
    public function list(string $code, Request $request, EntityManagerInterface $em, EnumLabelResolver $enumLabels): Response
    {
        $this->denyAccessUnlessGranted(attribute: 'read_module', subject: 'system');

        /** @var Module|null $module */
        $module = $em->getRepository(Module::class)->findOneBy(['code' => $code, 'enabled' => true]);
        if (!$module) {
            return $this->json(['error' => 'Module not found or disabled'], 404);
        }

        $views = $module->getViews()->filter(fn (ModuleView $view) => $view->isEnabled());

        // Filter views by required permission if user is not admin
        $user = $this->getUserOrThrow();
        if (!$user->isAdmin()) {
            $views = $views->filter(function (ModuleView $view) {
                $requiredPermission = $view->getRequiredPermission();
                if (!$requiredPermission) {
                    return true;
                }

                return $this->isGranted($requiredPermission, $view->getModule()->getCode());
            });
        }

        // Prepare data for each view
        $company = $this->currentCompany($request, $em);
        $data = [];
        foreach ($views as $view) {
            $data[] = [
                'id' => $view->getId(),
                'type' => self::normalizeViewType($view->getViewType()),
                'resource' => $view->getResource(),
                'title' => $this->ui->text($view->getTitle(), $request->getLocale()),
                'endpoint' => $view->getEndpoint(),
                'schema' => $this->ui->tree($enumLabels->expand($view->getSchema() ?? [], $request->getLocale(), $company), $request->getLocale()),
                'filters' => $this->ui->tree($enumLabels->expand($view->getFilters() ?? [], $request->getLocale(), $company), $request->getLocale()),
                'actions' => $this->ui->tree($view->getActions(), $request->getLocale()),
                'defaultSort' => $view->getDefaultSort(),
                'requiredPermission' => $view->getRequiredPermission(),
            ];
        }

        return $this->json($data, 200, [], ['groups' => ['summary']]);
    }

    #[Route(name: 'show', methods: ['GET'], path: '/{type}')]
    public function show(string $code, string $type, Request $request, EntityManagerInterface $em, EnumLabelResolver $enumLabels): Response
    {
        $this->denyAccessUnlessGranted(attribute: 'read_module', subject: 'system');

        /** @var Module|null $module */
        $module = $em->getRepository(Module::class)->findOneBy(['code' => $code, 'enabled' => true]);
        if (!$module) {
            return $this->json(['error' => 'Module not found or disabled'], 404);
        }

        $type = self::normalizeViewType($type);
        $resource = $request->query->get('resource');

        $candidates = $module->getViews()->filter(
            fn (ModuleView $v) => self::normalizeViewType($v->getViewType()) === $type && $v->isEnabled()
        );

        // Un module a autant de vues d'un même type que de ressources : sans ce filtre,
        // /crm/contacts et /crm/quotes recevraient la même vue (la première trouvée).
        if ($resource) {
            $matching = $candidates->filter(fn (ModuleView $v) => $v->getResource() === $resource);

            if ($matching->isEmpty()) {
                // Une fiche détail non déclarée se dérive de la liste : mêmes colonnes,
                // même endpoint. Cela évite qu'un clic sur une ligne mène à une page
                // introuvable tant qu'aucune vue détail spécifique n'est écrite.
                if ('detail' === $type) {
                    $derived = $this->deriveDetailFromList($module, $resource, $enumLabels, $request->getLocale());

                    if ($derived) {
                        return $this->json($derived, 200, [], ['groups' => ['details']]);
                    }
                }

                return $this->json([
                    'error' => sprintf('No "%s" view declared for resource "%s" in module "%s".', $type, $resource, $code),
                ], 404);
            }

            $candidates = $matching;
        }

        /** @var ModuleView|false $view */
        $view = $candidates->first();
        if (!$view) {
            return $this->json(['error' => 'View not found or disabled'], 404);
        }

        // Check permission
        $user = $this->getUserOrThrow();
        if (!$user->isAdmin()) {
            $requiredPermission = $view->getRequiredPermission();
            if ($requiredPermission && !$this->isGranted($requiredPermission, $view->getModule()->getCode())) {
                return $this->json(['error' => 'Access denied'], 403);
            }
        }

        $locale = $request->getLocale();
        $company = $this->currentCompany($request, $em);

        $data = [
            'id' => $view->getId(),
            'type' => self::normalizeViewType($view->getViewType()),
            'resource' => $view->getResource(),
            'title' => $this->ui->text($view->getTitle(), $locale),
            // Les énumérations citées par le descripteur sont développées en
            // libellés traduits ici, et non au peuplement : ils suivent ainsi la
            // langue de la requête.
            'schema' => $this->ui->tree($enumLabels->expand($view->getSchema() ?? [], $locale, $company), $locale),
            'endpoint' => $view->getEndpoint(),
            'filters' => $this->ui->tree($enumLabels->expand($view->getFilters() ?? [], $locale, $company), $locale),
            'actions' => $this->ui->tree($view->getActions(), $locale),
            'defaultSort' => $view->getDefaultSort(),
            'requiredPermission' => $view->getRequiredPermission(),
        ];

        return $this->json($data, 200, [], ['groups' => ['details']]);
    }

    /**
     * Construit un descripteur de fiche détail à partir de la vue liste d'une
     * ressource : les colonnes de liste décrivent déjà les champs à afficher et
     * l'endpoint est le même (le moteur y ajoute /{id}).
     *
     * @return array<string, mixed>|null null si la ressource n'a pas de vue liste
     */
    private function deriveDetailFromList(Module $module, string $resource, EnumLabelResolver $enumLabels, string $locale): ?array
    {
        /** @var ModuleView|false $list */
        $list = $module->getViews()
            ->filter(fn (ModuleView $v) => $v->isEnabled()
                && 'list' === self::normalizeViewType($v->getViewType())
                && $v->getResource() === $resource)
            ->first();

        if (!$list) {
            return null;
        }

        return [
            'id' => $list->getId(),
            'type' => 'detail',
            'resource' => $resource,
            'title' => $this->ui->text($list->getTitle(), $locale),
            'endpoint' => $list->getEndpoint(),
            'schema' => $this->ui->tree($enumLabels->expand(['columns' => $list->getSchema()['columns'] ?? []], $locale), $locale),
            'filters' => [],
            'actions' => $this->ui->tree($list->getActions(), $locale),
            'defaultSort' => null,
            'requiredPermission' => $list->getRequiredPermission(),
            'derivedFrom' => 'list',
        ];
    }

    /**
     * Aligne les variantes historiques de viewType sur le vocabulaire du moteur
     * frontend ('list' | 'form' | 'kanban' | 'calendar' | 'detail'). Des seeders
     * ont écrit 'details' au pluriel, que le frontend ne sait pas router.
     */
    private static function normalizeViewType(string $type): string
    {
        return match ($type) {
            'details' => 'detail',
            'lists' => 'list',
            'forms' => 'form',
            default => $type,
        };
    }
}
