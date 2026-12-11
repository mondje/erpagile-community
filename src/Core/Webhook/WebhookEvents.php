<?php

declare(strict_types=1);

namespace App\Core\Webhook;

use Doctrine\ORM\EntityManagerInterface;

/**
 * Names of webhook events: `{module}.{record}.{created|updated|deleted}`, from
 * the entity's module and class (`App\Modules\CRM\…\Customer` →
 * `crm.customer.created`). Records of the core (users, menus, settings) are
 * not sent.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class WebhookEvents
{
    public const ACTIONS = ['created', 'updated', 'deleted'];
    public const PING = 'webhook.ping';

    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    /** `crm.customer` for an entity of a module, null otherwise. */
    public static function type(object|string $entity): ?string
    {
        $class = is_object($entity) ? $entity::class : $entity;
        $class = preg_replace('/^.*__CG__\\\\/', '', $class) ?? $class;
        if (!preg_match('/^App\\\\Modules\\\\([A-Za-z0-9]+)\\\\.*\\\\([A-Za-z0-9]+)$/', $class, $m)) {
            return null;
        }

        return self::moduleCode($m[1]).'.'.self::snake($m[2]);
    }

    /** Folder name → module code (CRM → crm, PointOfSale → point_of_sale). */
    public static function moduleCode(string $dir): string
    {
        return strtoupper($dir) === $dir ? strtolower($dir) : self::snake($dir);
    }

    private static function snake(string $name): string
    {
        return strtolower((string) preg_replace('/(?<!^)[A-Z]/', '_$0', $name));
    }

    /**
     * Every event available on this installation, by module.
     *
     * @return array<string, list<string>> module => events
     */
    public function catalog(): array
    {
        $out = [];
        foreach ($this->em->getMetadataFactory()->getAllMetadata() as $meta) {
            if ($meta->isMappedSuperclass || $meta->isEmbeddedClass || null === $type = self::type($meta->getName())) {
                continue;
            }
            [$module] = explode('.', $type, 2);
            foreach (self::ACTIONS as $action) {
                $out[$module][] = $type.'.'.$action;
            }
        }
        ksort($out);

        return array_map(static function (array $events): array {
            sort($events);

            return $events;
        }, $out);
    }
}
