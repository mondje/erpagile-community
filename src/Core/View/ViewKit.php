<?php

declare(strict_types=1);

namespace App\Core\View;

/**
 * Fabrique les descripteurs standard d'une ressource à partir d'une déclaration courte.
 *
 * Une ressource ordinaire a toujours les mêmes vues : une liste (avec création
 * et export), un formulaire (enregistrer, annuler), une fiche (modifier,
 * supprimer, transitions métier) et parfois un kanban. Les écrire à la main
 * coûtait ~150 lignes par ressource et laissait diverger les conventions d'une
 * ressource à l'autre (permissions mal nommées, fiche sans bouton supprimer…).
 *
 * Déclaration :
 *   'resource'  => 'employees',                    segment d'URL (/hr/employees)
 *   'endpoint'  => '/api/hr/employees',            collection REST (ResourceController)
 *   'perm'      => 'employees',                    suffixe des permissions view_/create_/edit_/delete_
 *   'title'     => 'Employés', 'new' => 'Nouvel employé', 'edit' => 'Modifier l\'employé'
 *   'columns'   => [...],                          colonnes de la liste
 *   'filters'   => [...], 'metrics' => [...], 'sort' => ['field', 'direction']
 *   'form'      => [sections],                     sections du formulaire
 *   'pdf'       => true,                               bouton « PDF » sur la fiche ({endpoint}/{id}/pdf)
 *   'detail'    => [sections],                     sections de la fiche (sinon dérivées du formulaire)
 *   'transitions' => [actions],                    boutons de workflow de la fiche
 *   'kanban'    => ['groupBy' => ..., 'groupEndpoint' => ..., 'card' => [...]]
 *   'related'   => [sections table/collection ajoutées à la fiche]
 *   'calendar'  => ['start' => 'startDate', 'end' => 'endDate', 'title' => ..., 'color' => 'leaveType.color']
 *   'editableWhen' => ['status' => ['draft']]      boutons Modifier/Supprimer de la fiche limités à ces états
 *   'query'     => ['side' => 'customer']          filtre fixe des vues de collection (liste, kanban,
 *                                                  calendrier) ; fiche et formulaire gardent l'endpoint nu
 *   'image'     => 'photo'                         image de l'enregistrement : en-tête de la fiche
 *   'cards'     => ['image' => 'photo', 'title' => 'fullName', 'subtitle' => ..., 'fields' => [...],
 *                   'badge' => [...]]              vue en cartes (trombinoscope), mêmes filtres que la liste
 *   'orgchart'  => ['endpoint' => ..., 'parentField' => 'managerId', 'title' => 'name', ...]
 *                                                  organigramme (arbre servi par son propre endpoint)
 *   'documents' => [['label', 'endpoint' ({id}), 'icon', 'visibleWhen']]   documents de la fiche (badge…)
 *   'collectionDocuments' => [['label', 'endpoint', 'icon']]  documents d'une sélection, servis
 *                                                  avec les filtres actifs (planche de badges…)
 *   'listActions' => [actions]                     actions de la barre de la liste (type 'action' : POST
 *                                                  sur l'endpoint, `fields` éventuels, `message` renvoyé affiché)
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ViewKit
{
    /**
     * @param array<string, mixed> $spec
     *
     * @return list<array<string, mixed>>
     */
    public static function resource(array $spec): array
    {
        $resource = $spec['resource'];
        $endpoint = $spec['endpoint'];
        $perm = $spec['perm'];
        $sort = $spec['sort'] ?? ['createdAt', 'desc'];
        $collection = empty($spec['query']) ? $endpoint : $endpoint.'?'.http_build_query($spec['query']);
        $document = static fn (array $d): array => ['label' => $d['label'], 'type' => 'document', 'endpoint' => $d['endpoint'], 'permission' => $d['permission'] ?? 'view_'.$perm, 'icon' => $d['icon'] ?? 'file-text']
            + (isset($d['visibleWhen']) ? ['visibleWhen' => $d['visibleWhen']] : []);
        $collectionDocuments = array_map($document, $spec['collectionDocuments'] ?? []);
        $createAction = ($spec['creatable'] ?? true) ? [['label' => $spec['new'], 'type' => 'create', 'permission' => 'create_'.$perm, 'icon' => 'plus', 'variant' => 'primary']] : [];
        $listFilters = array_merge([['name' => 'q', 'label' => $spec['search'] ?? 'Rechercher', 'type' => 'search']], $spec['filters'] ?? []);

        $listSchema = ['columns' => $spec['columns']];
        if (isset($spec['metrics'])) {
            $listSchema['metrics'] = $spec['metrics'];
        }
        if (isset($spec['footerTotals'])) {
            $listSchema['footerTotals'] = $spec['footerTotals'];
        }

        $views = [[
            'resource' => $resource,
            'type' => 'list',
            'title' => $spec['title'],
            'endpoint' => $collection,
            'schema' => $listSchema,
            'filters' => $listFilters,
            'actions' => array_values(array_filter([
                ($spec['creatable'] ?? true) ? ['label' => $spec['new'], 'type' => 'create', 'permission' => 'create_'.$perm, 'icon' => 'plus', 'variant' => 'primary'] : null,
                ['label' => 'Exporter', 'type' => 'export', 'permission' => 'view_'.$perm, 'icon' => 'download'],
                ...$collectionDocuments,
                ...($spec['listActions'] ?? []),
                ['label' => 'Supprimer la sélection', 'type' => 'bulk-delete', 'permission' => 'delete_'.$perm, 'icon' => 'trash'],
            ])),
            'sort' => ['field' => $sort[0], 'direction' => $sort[1]],
            'permission' => 'view_'.$perm,
        ]];

        if (isset($spec['form'])) {
            // Une date obligatoire (facture, règlement, mouvement…) se saisit
            // presque toujours au jour même : le formulaire la propose.
            $spec['form'] = array_map(static function (array $section): array {
                $section['fields'] = array_map(
                    static fn (array $field): array => ('date' === ($field['type'] ?? null) && ($field['required'] ?? false) && !array_key_exists('default', $field))
                        ? $field + ['default' => 'today']
                        : $field,
                    $section['fields'] ?? []
                );

                return $section;
            }, $spec['form']);

            $views[] = [
                'resource' => $resource,
                'type' => 'form',
                'title' => $spec['new'],
                'endpoint' => $endpoint,
                'schema' => ['sections' => $spec['form'], 'editTitle' => $spec['edit'] ?? $spec['title']],
                'actions' => [
                    ['label' => 'Enregistrer', 'type' => 'save', 'icon' => 'check'],
                    ['label' => 'Annuler', 'type' => 'cancel', 'icon' => 'x'],
                ],
                'permission' => 'create_'.$perm,
            ];
        }

        $detailSections = $spec['detail'] ?? self::detailFromForm($spec['form'] ?? []);

        if (!empty($spec['transitions'])) {
            $detailSections[] = ['label' => 'Actions', 'type' => 'action-group', 'actions' => $spec['transitions']];
        }

        foreach ($spec['related'] ?? [] as $section) {
            $detailSections[] = $section;
        }

        $views[] = [
            'resource' => $resource,
            'type' => 'detail',
            'title' => $spec['record'] ?? $spec['title'],
            'endpoint' => $endpoint,
            'schema' => ['sections' => $detailSections, 'titleField' => $spec['titleField'] ?? null, 'statusField' => $spec['statusField'] ?? null] + (isset($spec['image']) ? ['imageField' => $spec['image']] : []),
            'actions' => array_values(array_filter([
                // Document imprimable servi par `{endpoint}/{id}/pdf`.
                !empty($spec['pdf']) ? ['label' => 'PDF', 'type' => 'document', 'endpoint' => rtrim($endpoint, '/').'/{id}/pdf', 'permission' => 'view_'.$perm, 'icon' => 'file-text'] : null,
                ...array_map($document, $spec['documents'] ?? []),
                ($spec['editable'] ?? true) ? array_filter(['label' => 'Modifier', 'type' => 'edit', 'permission' => 'edit_'.$perm, 'icon' => 'pencil', 'visibleWhen' => $spec['editableWhen'] ?? null]) : null,
                ($spec['deletable'] ?? true) ? array_filter(['label' => 'Supprimer', 'type' => 'delete', 'permission' => 'delete_'.$perm, 'icon' => 'trash', 'variant' => 'danger', 'confirm' => 'Supprimer définitivement cet enregistrement ?', 'visibleWhen' => $spec['deletableWhen'] ?? $spec['editableWhen'] ?? null]) : null,
            ])),
            'permission' => 'view_'.$perm,
        ];

        if (isset($spec['kanban'])) {
            $views[] = [
                'resource' => $resource,
                'type' => 'kanban',
                'title' => $spec['title'],
                'endpoint' => $collection,
                'schema' => ['kanban' => $spec['kanban']],
                'actions' => ($spec['creatable'] ?? true) ? [['label' => $spec['new'], 'type' => 'create', 'permission' => 'create_'.$perm, 'icon' => 'plus', 'variant' => 'primary']] : [],
                'permission' => 'view_'.$perm,
            ];
        }

        if (isset($spec['cards'])) {
            $views[] = [
                'resource' => $resource,
                'type' => 'cards',
                'title' => $spec['title'],
                'endpoint' => $collection,
                'schema' => ['cards' => $spec['cards']],
                'filters' => $listFilters,
                'actions' => [...$createAction, ...$collectionDocuments],
                'sort' => ['field' => $sort[0], 'direction' => $sort[1]],
                'permission' => 'view_'.$perm,
            ];
        }

        if (isset($spec['orgchart'])) {
            $chart = $spec['orgchart'];
            $views[] = [
                'resource' => $resource,
                'type' => 'orgchart',
                'title' => $chart['label'] ?? $spec['title'],
                'endpoint' => $chart['endpoint'],
                'schema' => ['orgchart' => array_diff_key($chart, ['endpoint' => true, 'filters' => true, 'label' => true])],
                'filters' => $chart['filters'] ?? [],
                'actions' => $collectionDocuments,
                'permission' => 'view_'.$perm,
            ];
        }

        // Planning (tableau des réservations par chambre et par jour) : une ligne
        // par ressource (`rowsEndpoint`), une barre par élément de la collection.
        if (isset($spec['planning'])) {
            $views[] = [
                'resource' => $resource,
                'type' => 'planning',
                'title' => $spec['planning']['label'] ?? $spec['title'],
                'endpoint' => $collection,
                'schema' => ['planning' => array_diff_key($spec['planning'], ['label' => true])],
                'actions' => ($spec['creatable'] ?? true) ? [['label' => $spec['new'], 'type' => 'create', 'permission' => 'create_'.$perm, 'icon' => 'plus', 'variant' => 'primary']] : [],
                'permission' => 'view_'.$perm,
            ];
        }

        if (isset($spec['calendar'])) {
            $views[] = [
                'resource' => $resource,
                'type' => 'calendar',
                'title' => $spec['title'],
                'endpoint' => $collection,
                'schema' => ['calendar' => $spec['calendar']],
                'actions' => ($spec['creatable'] ?? true) ? [['label' => $spec['new'], 'type' => 'create', 'permission' => 'create_'.$perm, 'icon' => 'plus', 'variant' => 'primary']] : [],
                'permission' => 'view_'.$perm,
            ];
        }

        return $views;
    }

    /**
     * Sections de fiche dérivées du formulaire : un champ relation saisi par
     * identifiant (`departmentId`) s'affiche par le libellé de sa référence
     * (`department.name`), sauf si le champ nomme lui-même `display`.
     *
     * @param list<array<string, mixed>> $sections
     *
     * @return list<array<string, mixed>>
     */
    public static function detailFromForm(array $sections): array
    {
        return array_map(static function (array $section): array {
            $section['fields'] = array_map(static function (array $field): array {
                if ('relation' === $field['type']) {
                    $base = preg_replace('/Id$/', '', $field['name']);
                    $field = [
                        'name' => $field['display'] ?? $base.'.'.($field['labelKey'] ?? 'name'),
                        'label' => $field['label'],
                        'type' => 'text',
                    ];
                }

                unset($field['required'], $field['colspan'], $field['placeholder'], $field['hint']);

                return $field;
            }, $section['fields'] ?? []);

            return $section;
        }, $sections);
    }

    /**
     * Tableau de bord d'un module : des widgets lisant une même réponse.
     *
     * Widgets : kpi (chiffre, icône, lien), bars (barres horizontales),
     * donut (répartition), funnel (étapes ordonnées). `path` désigne la valeur
     * dans la réponse de l'endpoint ; `format` : number, currency, compact.
     *
     * @param list<array<string, mixed>> $widgets
     *
     * @return list<array<string, mixed>>
     */
    public static function dashboard(string $title, string $endpoint, string $permission, array $widgets, string $resource = 'dashboard'): array
    {
        return [[
            'resource' => $resource,
            'type' => 'dashboard',
            'title' => $title,
            'endpoint' => $endpoint,
            'schema' => ['widgets' => $widgets],
            'actions' => [],
            'permission' => $permission,
        ]];
    }

    /** Transition de workflow : bouton de fiche appelant {endpoint}/{id}/{action}. */
    public static function transition(string $endpoint, string $action, string $label, string $perm, ?string $confirm = null, string $variant = 'secondary'): array
    {
        return array_filter([
            'label' => $label,
            'type' => 'action',
            'endpoint' => $endpoint.'/{id}/'.$action,
            'method' => 'POST',
            'permission' => 'edit_'.$perm,
            'variant' => $variant,
            'confirm' => $confirm,
            'successMessage' => $label.' : effectué.',
        ], static fn ($v) => null !== $v);
    }
}
