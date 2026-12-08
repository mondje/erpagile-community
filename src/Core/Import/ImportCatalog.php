<?php

declare(strict_types=1);

namespace App\Core\Import;

use App\Core\View\EnumLabelResolver;
use App\Core\View\UiTranslator;
use App\Entity\Company;
use App\Entity\Module;
use App\Entity\ModuleView;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Ce qui peut s'importer : toute ressource du moteur qui a un formulaire de
 * création, dans un module installé où l'utilisateur écrit. Les champs sont
 * ceux du formulaire (libellés traduits, choix des énumérations, relations à
 * retrouver par leur nom) ; les lignes d'un document sont celles de la
 * collection de sa fiche ; les actions proposées après import sont les
 * transitions sans champ de la fiche (« Valider l'écriture »…).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ImportCatalog
{
    /** Types de champ qu'une cellule de tableur peut remplir. */
    /** Reprise de l'existant d'une première installation : mis en avant dans l'assistant. */
    private const RECOMMENDED = [
        'crm:customers', 'crm:contacts', 'crm:products', 'crm:product-categories', 'purchase:suppliers',
        'hr:departments', 'hr:employees', 'accounting:accounts', 'accounting:entries',
        'accounting:customer-invoices', 'accounting:supplier-bills', 'inventory:warehouses', 'inventory:counts',
        'estate:owners', 'estate:properties', 'estate:units', 'estate:tenants', 'pharmacy:medicines', 'pharmacy:lots',
        'pharmacy:patients', 'hotel:rooms', 'hotel:guests', 'restaurant:items', 'payroll:profiles',
    ];

    /** Documents vivants qui ne se reprennent pas d'un tableur (sessions de caisse, ventes du comptoir…). */
    private const EXCLUDED = ['pos:sessions', 'pos:payments', 'retail:sales', 'payroll:runs', 'pharmacy:claims', 'accounting:fiscal-years', 'estate:owner-statements', 'restaurant:orders'];

    private const TYPES = ['text', 'email', 'url', 'tel', 'phone', 'textarea', 'color', 'number', 'currency', 'range', 'date', 'datetime', 'time', 'month', 'boolean', 'select', 'relation', 'tags', 'weekdays'];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly EnumLabelResolver $enums,
        private readonly UiTranslator $ui,
    ) {
    }

    /** @return list<array<string, mixed>> */
    public function targets(User $user, string $locale, ?Company $company): array
    {
        $targets = [];
        /** @var Module $module */
        foreach ($this->em->getRepository(Module::class)->findBy(['installed' => true, 'enabled' => true]) as $module) {
            if (!self::writable($user, $module->getCode())) {
                continue;
            }
            $byType = [];
            foreach ($module->getViews() as $view) {
                if ($view->isEnabled() && $view->getResource()) {
                    $byType[$view->getResource()][$view->getViewType()] ??= $view;
                }
            }
            foreach ($byType as $resource => $views) {
                $key = $module->getCode().':'.$resource;
                // Réglages (une ligne par société) et documents vivants : pas d'import.
                if (in_array($key, self::EXCLUDED, true) || str_ends_with((string) $resource, 'settings')) {
                    continue;
                }
                $form = $views['form'] ?? null;
                if (null === $form || !$form->getEndpoint()) {
                    continue;
                }
                $target = $this->target($module, (string) $resource, $form, $views['detail'] ?? null, $views['list'] ?? null, $locale, $company);
                if (null !== $target) {
                    $targets[] = $target;
                }
            }
        }
        usort($targets, static fn (array $a, array $b) => strcoll($a['moduleName'], $b['moduleName']) ?: strcoll($a['title'], $b['title']));

        return $targets;
    }

    /** @return array<string, mixed>|null */
    public function find(User $user, string $key, string $locale, ?Company $company): ?array
    {
        foreach ($this->targets($user, $locale, $company) as $target) {
            if ($target['key'] === $key) {
                return $target;
            }
        }

        return null;
    }

    public static function writable(User $user, string $module): bool
    {
        if ($user->isAdmin()) {
            return true;
        }
        $access = $user->getModuleAccess($module);

        return null !== $access && $access->hasAtLeastAccessLevel('WRITE');
    }

    /** @return array<string, mixed>|null */
    private function target(Module $module, string $resource, ModuleView $form, ?ModuleView $detail, ?ModuleView $list, string $locale, ?Company $company): ?array
    {
        $schema = $this->resolve($form->getSchema() ?? [], $locale, $company);
        // Un fichier rempli en français s'importe aussi depuis une interface en anglais (et inversement).
        $aliases = $this->aliases($form->getSchema() ?? [], $company);
        $fields = [];
        foreach ($schema['sections'] ?? [] as $section) {
            foreach ($section['fields'] ?? [] as $field) {
                if (null !== ($normalized = self::field($field, $aliases))) {
                    $fields[$normalized['name']] = $normalized;
                }
            }
        }
        if ([] === $fields) {
            return null;
        }

        $lines = null;
        $actions = [];
        if (null !== $detail) {
            $detailSchema = $this->resolve($detail->getSchema() ?? [], $locale, $company);
            $detailAliases = $this->aliases($detail->getSchema() ?? [], $company);
            foreach ($detailSchema['sections'] ?? [] as $section) {
                if ('collection' === ($section['type'] ?? null) && null === $lines && !empty($section['createEndpoint']) && str_contains((string) $section['createEndpoint'], '{id}')) {
                    $lineFields = [];
                    foreach ($section['fields'] ?? [] as $field) {
                        if (null !== ($normalized = self::field($field, $detailAliases))) {
                            $lineFields[$normalized['name']] = $normalized;
                        }
                    }
                    if ([] !== $lineFields) {
                        $lines = ['label' => (string) ($section['label'] ?? ''), 'createEndpoint' => (string) $section['createEndpoint'], 'fields' => array_values($lineFields)];
                    }
                }
                if ('action-group' === ($section['type'] ?? null)) {
                    foreach ($section['actions'] ?? [] as $action) {
                        $actions[] = $action;
                    }
                }
            }
            foreach ($this->ui->tree($detail->getActions(), $locale) as $action) {
                $actions[] = $action;
            }
        }

        $after = [];
        foreach ($actions as $action) {
            $endpoint = (string) ($action['endpoint'] ?? '');
            if ('action' !== ($action['type'] ?? null) || 'POST' !== strtoupper((string) ($action['method'] ?? 'POST')) || !empty($action['fields'])
                || !preg_match('#^/api/[a-z0-9/_-]+/\{id\}/[a-z0-9_-]+$#', $endpoint)) {
                continue;
            }
            $after[$endpoint] = ['endpoint' => $endpoint, 'label' => (string) ($action['label'] ?? $endpoint)];
        }

        $title = $list?->getTitle() ?? $form->getTitle();

        return [
            'key' => $module->getCode().':'.$resource,
            'recommended' => in_array($module->getCode().':'.$resource, self::RECOMMENDED, true),
            'module' => $module->getCode(),
            'moduleName' => (string) $this->ui->text($module->getName(), $locale),
            'resource' => $resource,
            'title' => (string) $this->ui->text($title, $locale),
            'endpoint' => (string) $form->getEndpoint(),
            'fields' => array_values($fields),
            'lines' => $lines,
            'actions' => array_values($after),
        ];
    }

    /** @return array<string, mixed> */
    private function resolve(array $schema, string $locale, ?Company $company): array
    {
        return $this->ui->tree($this->enums->expand($schema, $locale, $company), $locale);
    }

    /**
     * Libellés des choix dans chaque langue de l'application : champ => valeur => libellés.
     *
     * @return array<string, array<string, list<string>>>
     */
    private function aliases(array $schema, ?Company $company): array
    {
        $aliases = [];
        foreach (['fr', 'en'] as $locale) {
            $resolved = $this->resolve($schema, $locale, $company);
            foreach ($resolved['sections'] ?? [] as $section) {
                foreach ($section['fields'] ?? [] as $field) {
                    foreach (is_array($field['options'] ?? null) ? $field['options'] : [] as $key => $option) {
                        [$value, $label] = is_array($option) ? [(string) ($option['value'] ?? $key), (string) ($option['label'] ?? '')] : [(string) $key, (string) $option];
                        $aliases[(string) ($field['name'] ?? '')][$value][] = $label;
                    }
                }
            }
        }

        return $aliases;
    }

    /**
     * @param array<string, mixed>                       $field
     * @param array<string, array<string, list<string>>> $aliases
     *
     * @return array<string, mixed>|null
     */
    private static function field(array $field, array $aliases = []): ?array
    {
        $type = (string) ($field['type'] ?? 'text');
        if (!in_array($type, self::TYPES, true) || !empty($field['readOnly']) || empty($field['name']) || str_contains((string) $field['name'], '.')) {
            return null;
        }
        $out = [
            'name' => (string) $field['name'],
            'label' => (string) ($field['label'] ?? $field['name']),
            'type' => $type,
            'required' => !empty($field['required']),
        ];
        if (isset($field['options']) && is_array($field['options'])) {
            $options = [];
            foreach ($field['options'] as $key => $option) {
                $options[] = is_array($option)
                    ? ['value' => (string) ($option['value'] ?? $key), 'label' => (string) ($option['label'] ?? $option['value'] ?? $key)]
                    : ['value' => (string) $key, 'label' => (string) $option];
            }
            foreach ($field['exclude'] ?? [] as $excluded) {
                $options = array_values(array_filter($options, static fn (array $o) => $o['value'] !== (string) $excluded));
            }
            foreach ($options as $i => $option) {
                $options[$i]['aliases'] = array_values(array_unique(array_diff($aliases[$out['name']][$option['value']] ?? [], [$option['label'], ''])));
            }
            $out['options'] = $options;
        }
        if ('relation' === $type) {
            if (empty($field['endpoint'])) {
                return null;
            }
            $out['endpoint'] = (string) $field['endpoint'];
            $out['labelKey'] = (string) ($field['labelKey'] ?? 'name');
        }
        if (isset($field['default']) && is_scalar($field['default'])) {
            $out['default'] = $field['default'];
        }
        if (isset($field['hint'])) {
            $out['hint'] = (string) $field['hint'];
        }

        return $out;
    }
}
