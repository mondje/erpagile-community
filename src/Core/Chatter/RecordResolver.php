<?php

declare(strict_types=1);

namespace App\Core\Chatter;

use App\Core\Http\InternalRequest;
use App\Core\View\EnumLabelResolver;
use App\Core\View\UiTranslator;
use App\Entity\Company;
use App\Entity\Module;
use App\Entity\ModuleView;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Désigne une fiche du moteur (module, ressource, identifiant) et vérifie que
 * l'utilisateur la voit : la fiche est demandée à son API en sous-requête,
 * avec ses droits et sa société. Donne aussi son libellé, sa route à l'écran
 * et les libellés de ses champs (historique des modifications).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class RecordResolver
{
    /** @var array<string, array<string, mixed>|null> */
    private array $cache = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly InternalRequest $http,
        private readonly UiTranslator $ui,
        private readonly EnumLabelResolver $enums,
    ) {
    }

    /**
     * Null si la fiche n'existe pas ou si l'utilisateur ne la voit pas.
     *
     * @return array<string, mixed>|null {key, module, resource, id, endpoint, route, label, fields}
     */
    public function resolve(string $module, string $resource, string $id, string $locale, ?Company $company): ?array
    {
        if (!preg_match('/^[a-z][a-z0-9_]{0,39}$/', $module) || !preg_match('/^[a-z][a-z0-9-]{0,59}$/', $resource) || !Uuid::isValid($id)) {
            return null;
        }
        $key = $module.':'.$resource.':'.$id;
        if (array_key_exists($key, $this->cache)) {
            return $this->cache[$key];
        }

        /** @var Module|null $entity */
        $entity = $this->em->getRepository(Module::class)->findOneBy(['code' => $module, 'installed' => true, 'enabled' => true]);
        $views = [];
        foreach ($entity?->getViews() ?? [] as $view) {
            /** @var ModuleView $view */
            if ($view->isEnabled() && $view->getResource() === $resource) {
                $views[$view->getViewType()] ??= $view;
            }
        }
        $endpoint = ($views['detail'] ?? $views['list'] ?? $views['form'] ?? null)?->getEndpoint();
        if (null === $endpoint || !str_starts_with($endpoint, '/api/')) {
            return $this->cache[$key] = null;
        }
        $endpoint = (string) strtok($endpoint, '?');
        $record = $this->http->json(rtrim($endpoint, '/').'/'.$id);
        if (null === $record || ($record['id'] ?? null) !== $id) {
            return $this->cache[$key] = null;
        }

        $detail = isset($views['detail']) ? $this->resolveSchema($views['detail']->getSchema() ?? [], $locale, $company) : [];
        $form = isset($views['form']) ? $this->resolveSchema($views['form']->getSchema() ?? [], $locale, $company) : [];
        $fields = [];
        foreach ([$form, $detail] as $schema) {
            foreach ($schema['sections'] ?? [] as $section) {
                if (in_array($section['type'] ?? null, ['collection', 'action-group'], true)) {
                    continue;
                }
                foreach ($section['fields'] ?? [] as $field) {
                    $name = (string) preg_replace('/Id$/', '', (string) ($field['name'] ?? ''));
                    $name = (string) explode('.', $name)[0];
                    if ('' === $name || isset($fields[$name])) {
                        continue;
                    }
                    $options = [];
                    foreach (is_array($field['options'] ?? null) ? $field['options'] : [] as $value => $option) {
                        is_array($option) ? $options[(string) ($option['value'] ?? $value)] = (string) ($option['label'] ?? '') : $options[(string) $value] = (string) $option;
                    }
                    $fields[$name] = ['label' => (string) ($field['label'] ?? $name), 'options' => $options];
                }
            }
        }

        return $this->cache[$key] = [
            'key' => $module.':'.$resource,
            'module' => $module,
            'resource' => $resource,
            'id' => $id,
            'endpoint' => $endpoint,
            'route' => '/'.$module.'/'.$resource.'/'.$id,
            'label' => self::label($record, (string) ($detail['titleField'] ?? '')),
            'fields' => $fields,
        ];
    }

    /** @return array<string, mixed> */
    private function resolveSchema(array $schema, string $locale, ?Company $company): array
    {
        return $this->ui->tree($this->enums->expand($schema, $locale, $company), $locale);
    }

    private static function label(array $record, string $titleField): string
    {
        foreach (array_filter([$titleField, 'reference', 'number', 'name', 'fullName', 'label', 'title', 'subject', 'code']) as $path) {
            $value = $record;
            foreach (explode('.', $path) as $part) {
                $value = is_array($value) ? ($value[$part] ?? null) : null;
            }
            if (is_scalar($value) && '' !== trim((string) $value)) {
                return mb_substr(trim((string) $value), 0, 255);
            }
        }
        if (isset($record['firstName'], $record['lastName'])) {
            return trim($record['firstName'].' '.$record['lastName']);
        }

        return '#'.substr((string) ($record['id'] ?? ''), -6);
    }
}
