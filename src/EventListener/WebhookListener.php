<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Audit\AuditTrail;
use App\Core\Webhook\WebhookDispatcher;
use App\Core\Webhook\WebhookEvents;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;

/**
 * Turns the records of the modules created, changed or deleted in a flush into
 * webhook deliveries (WebhookDispatcher::queue), for the enabled webhooks of
 * the record's company that listen to the event. Nothing is done while no
 * webhook is enabled.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class WebhookListener
{
    private const SECRET = ['password', 'token', 'secret', 'apiKey', 'tokenHash', 'totpSecret', 'totpRecoveryCodes'];
    private const NOISE = ['updatedAt', 'createdAt', 'updatedBy', 'createdBy'];

    /** @var list<array{event: string, type: string, entity: object, id: ?string, company: ?string, changes: ?array<string, array{0: mixed, 1: mixed}>}> */
    private array $pending = [];

    public function __construct(private readonly WebhookDispatcher $dispatcher)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if (AuditTrail::isSuspended() || !$this->dispatcher->hasWebhooks()) {
            return;
        }
        $uow = $args->getObjectManager()->getUnitOfWork();
        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            $this->collect($entity, 'created', null);
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            $changes = $this->changes($uow, $entity);
            if ([] !== $changes) {
                $this->collect($entity, 'updated', $changes);
            }
        }
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            $this->collect($entity, 'deleted', null, true);
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ([] === $this->pending) {
            return;
        }
        $pending = $this->pending;
        $this->pending = [];
        foreach ($pending as $item) {
            $id = $item['id'] ?? (method_exists($item['entity'], 'getId') ? (string) $item['entity']->getId() : null);
            if (null === $item['company'] || null === $id || '' === $id) {
                continue;
            }
            $this->dispatcher->queue($item['company'], $item['event'], [
                'object' => ['type' => $item['type'], 'id' => $id, 'label' => self::label($item['entity'])],
                'changes' => $item['changes'],
            ]);
        }
    }

    /** @param array<string, array{0: mixed, 1: mixed}>|null $changes */
    private function collect(object $entity, string $action, ?array $changes, bool $deleted = false): void
    {
        $type = WebhookEvents::type($entity);
        if (null === $type) {
            return;
        }
        $this->pending[] = [
            'event' => $type.'.'.$action,
            'type' => $type,
            'entity' => $entity,
            // Kept now: the identifier and the company vanish with a deleted record.
            'id' => $deleted && method_exists($entity, 'getId') ? (string) $entity->getId() : null,
            'company' => self::companyId($entity),
            'changes' => $changes,
        ];
    }

    private static function companyId(object $entity): ?string
    {
        if (!method_exists($entity, 'getCompany')) {
            return null;
        }
        try {
            $company = $entity->getCompany();
        } catch (\Error) {
            return null;
        }

        return is_object($company) && method_exists($company, 'getId') ? $company->getId() : null;
    }

    /** @return array<string, array{0: mixed, 1: mixed}> */
    private function changes(UnitOfWork $uow, object $entity): array
    {
        $changes = [];
        foreach ($uow->getEntityChangeSet($entity) as $field => [$before, $after]) {
            if (in_array($field, self::NOISE, true)) {
                continue;
            }
            if (in_array($field, self::SECRET, true)) {
                $changes[$field] = ['•••', '•••'];
                continue;
            }
            $before = self::normalize($before);
            $after = self::normalize($after);
            if ($before !== $after) {
                $changes[$field] = [$before, $after];
            }
        }

        return $changes;
    }

    private static function normalize(mixed $value): mixed
    {
        return match (true) {
            $value instanceof \DateTimeInterface => '00:00:00' === $value->format('H:i:s') ? $value->format('Y-m-d') : $value->format(\DATE_ATOM),
            $value instanceof \BackedEnum => $value->value,
            $value instanceof \UnitEnum => $value->name,
            is_float($value) => round($value, 6),
            is_object($value) && method_exists($value, 'getId') => (string) $value->getId(),
            is_object($value) => method_exists($value, '__toString') ? (string) $value : null,
            default => $value,
        };
    }

    private static function label(object $entity): ?string
    {
        foreach (['getNumber', 'getReference', 'getFullName', 'getName', 'getTitle', 'getLabel', 'getEmail', 'getCode'] as $getter) {
            if (method_exists($entity, $getter)) {
                try {
                    $value = $entity->{$getter}();
                } catch (\Throwable) {
                    continue;
                }
                if (is_scalar($value) && '' !== (string) $value) {
                    return (string) $value;
                }
            }
        }

        return null;
    }
}
