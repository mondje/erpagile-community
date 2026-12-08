<?php

declare(strict_types=1);

namespace App\Core\View;

use App\Entity\Menu;
use App\Entity\Module;
use App\Entity\ModuleView;
use App\Shared\Enum\MenuType;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Écrit en base les descripteurs déclarés par un module : vues et menus.
 *
 * Les seeders historiques étaient idempotents « par sentinelle » : ils
 * s'arrêtaient dès qu'une vue liste existait, si bien qu'une vue ou une colonne
 * ajoutée au code n'atteignait jamais une base déjà installée. Ici l'écriture se
 * fait par clé naturelle — (module, ressource, type) pour une vue, code pour une
 * entrée de menu — et met à jour ce qui existe : rejouer le seeder après une
 * évolution (erpagile:module:reseed-ui, mise à jour du module) aligne la base sur
 * le code, sans dupliquer ni toucher aux données métier.
 *
 * Format d'une vue :
 *   ['resource' => 'employees', 'type' => 'list', 'title' => 'Employés',
 *    'endpoint' => '/api/hr/employees', 'schema' => [...], 'filters' => [...],
 *    'actions' => [...], 'sort' => ['field' => 'createdAt', 'direction' => 'desc'],
 *    'permission' => 'view_employees']
 *
 * Format d'un menu : voir CRMMenuSeeder::TREE.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class DescriptorSeeder
{
    /**
     * @param list<array<string, mixed>> $views
     */
    public static function views(EntityManagerInterface $em, string $moduleCode, array $views): void
    {
        $module = self::module($em, $moduleCode);
        $repository = $em->getRepository(ModuleView::class);

        foreach ($views as $definition) {
            $view = $repository->findOneBy([
                'module' => $module,
                'resource' => $definition['resource'],
                'viewType' => $definition['type'],
            ]) ?? (new ModuleView())
                ->setModule($module)
                ->setResource($definition['resource'])
                ->setViewType($definition['type']);

            $view
                ->setTitle($definition['title'])
                ->setEndpoint($definition['endpoint'])
                ->setSchema(self::keepExtensions($view->getSchema() ?? [], $definition['schema'] ?? []))
                ->setFilters($definition['filters'] ?? [])
                ->setActions($definition['actions'] ?? [])
                ->setDefaultSort($definition['sort'] ?? null)
                ->setRequiredPermission($definition['permission'] ?? null)
                ->setEnabled(true);

            $em->persist($view);
        }

        $em->flush();
    }

    /**
     * Actions ajoutées par d'autres modules (`extension`) gardées quand le
     * module propriétaire de la fiche republie ses vues (mise à jour,
     * réinstallation) ; une action d'origine qu'une extension remplace reste masquée.
     *
     * @param array<string, mixed> $old
     * @param array<string, mixed> $new
     *
     * @return array<string, mixed>
     */
    private static function keepExtensions(array $old, array $new): array
    {
        $extensions = [];
        foreach ($old['sections'] ?? [] as $section) {
            if ('action-group' === ($section['type'] ?? null)) {
                foreach ($section['actions'] ?? [] as $action) {
                    if (isset($action['extension'])) {
                        $extensions[] = $action;
                    }
                }
            }
        }
        if ([] === $extensions) {
            return $new;
        }
        foreach ($new['sections'] ?? [] as $i => $section) {
            if ('action-group' !== ($section['type'] ?? null)) {
                continue;
            }
            $replaced = array_filter(array_map(static fn (array $e): ?string => $e['replaced']['endpoint'] ?? null, $extensions));
            $actions = array_values(array_filter($section['actions'] ?? [], static fn (array $a): bool => !isset($a['extension']) && !in_array($a['endpoint'] ?? null, $replaced, true)));
            $new['sections'][$i]['actions'] = [...$actions, ...$extensions];

            return $new;
        }

        return $new;
    }

    /**
     * @param list<array<string, mixed>> $tree
     */
    public static function menus(EntityManagerInterface $em, string $moduleCode, array $tree): void
    {
        $module = self::module($em, $moduleCode);
        $repository = $em->getRepository(Menu::class);

        foreach ($tree as $position => $branch) {
            $code = $moduleCode.'.'.$branch['code'];
            $parent = $repository->findOneBy(['code' => $code]) ?? new Menu(code: $code, label: $branch['label'], type: MenuType::TOP_LEVEL);

            $parent
                ->setLabel($branch['label'])
                ->setIcon($branch['icon'] ?? null)
                ->setPosition($position)
                ->setModule($module)
                ->setRoute($branch['route'] ?? null)
                ->setRequiredPermission($branch['permission'] ?? null)
                ->setEnabled(true);
            $em->persist($parent);

            foreach ($branch['children'] ?? [] as $index => $child) {
                $childCode = $code.'.'.$child['code'];
                $item = $repository->findOneBy(['code' => $childCode]);

                if (!$item) {
                    $item = new Menu(code: $childCode, label: $child['label'], type: MenuType::DROPDOWN_ITEM);
                    $parent->addChild($item);
                }

                $item
                    ->setLabel($child['label'])
                    ->setIcon($child['icon'] ?? null)
                    ->setRoute($child['route'])
                    ->setPosition($index)
                    ->setModule($module)
                    ->setRequiredPermission($child['permission'] ?? null)
                    ->setEnabled(true);
                $em->persist($item);
            }
        }

        $em->flush();
    }

    /**
     * Retire les vues et menus d'un module (désinstallation).
     */
    public static function purge(EntityManagerInterface $em, string $moduleCode): void
    {
        $module = $em->getRepository(Module::class)->findOneBy(['code' => $moduleCode]);

        if (!$module) {
            return;
        }

        foreach ($em->getRepository(ModuleView::class)->findBy(['module' => $module]) as $view) {
            $em->remove($view);
        }

        // Enfants d'abord : la clé parent_id interdit de supprimer un parent référencé.
        $menus = $em->getRepository(Menu::class)->findBy(['module' => $module]);
        usort($menus, static fn (Menu $a, Menu $b) => (null === $a->getParent() ? 1 : 0) <=> (null === $b->getParent() ? 1 : 0));
        foreach ($menus as $menu) {
            $em->remove($menu);
        }

        $em->flush();
    }

    /**
     * Ajoute (ou retire, `$action = null`) l'action d'un autre module dans le
     * groupe d'actions d'une fiche : la Comptabilité ajoute « Facturer » à la
     * commande client du CRM, l'Inventaire remplace « Expédier » par une
     * expédition qui sort le stock. L'action porte la clé `extension` : rejouer
     * l'opération ne la duplique pas.
     *
     * `$replaces` : endpoint d'une action d'origine masquée par l'extension, et
     * rétablie quand l'extension est retirée (désinstallation).
     */
    public static function extendActionGroup(EntityManagerInterface $em, string $moduleCode, string $resource, string $key, ?array $action, ?string $replaces = null): void
    {
        $module = $em->getRepository(Module::class)->findOneBy(['code' => $moduleCode]);
        // Fiches : « details » (vues écrites à la main) ou « detail » (ViewKit).
        $view = $module ? $em->getRepository(ModuleView::class)->findOneBy(['module' => $module, 'viewType' => ['details', 'detail'], 'resource' => $resource]) : null;
        if (!$view) {
            return;
        }

        $schema = $view->getSchema() ?? [];
        foreach ($schema['sections'] ?? [] as $i => $section) {
            if ('action-group' !== ($section['type'] ?? null)) {
                continue;
            }
            $actions = [];
            $restored = null;
            foreach ($section['actions'] ?? [] as $existing) {
                if (($existing['extension'] ?? null) === $key) {
                    $restored = $existing['replaced'] ?? null;
                    continue;
                }
                if (null !== $action && null !== $replaces && ($existing['endpoint'] ?? null) === $replaces) {
                    $action['replaced'] = $existing;
                    continue;
                }
                $actions[] = $existing;
            }
            if (null !== $action) {
                if (is_array($restored) && !isset($action['replaced'])) {
                    $action['replaced'] = $restored;
                }
                $actions[] = ['extension' => $key] + $action;
            } elseif (is_array($restored)) {
                $actions[] = $restored;
            }
            $schema['sections'][$i]['actions'] = $actions;
            $view->setSchema($schema);

            return;
        }
    }

    private static function module(EntityManagerInterface $em, string $code): Module
    {
        $module = $em->getRepository(Module::class)->findOneBy(['code' => $code]);

        if (!$module) {
            throw new \RuntimeException(sprintf('Module "%s" not found — run the module installer first.', $code));
        }

        return $module;
    }
}
