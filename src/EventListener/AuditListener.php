<?php

declare(strict_types=1);

namespace App\EventListener;

use App\Audit\AuditTrail;
use App\Entity\AuditEntry;
use App\Entity\Log;
use App\Entity\Menu;
use App\Entity\Module;
use App\Entity\ModuleApp;
use App\Entity\ModuleMigration;
use App\Entity\ModuleView;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;
use Doctrine\ORM\UnitOfWork;

/**
 * Trace dans le journal d'audit toute création, modification et suppression
 * d'un enregistrement métier faite par un utilisateur.
 *
 * - Les changements sont lus au flush (champ => [avant, après]) et écrits
 *   après lui, une fois les identifiants connus.
 * - Les secrets (mot de passe, jetons) ne sont jamais écrits : seul le fait
 *   qu'ils ont changé l'est.
 * - Les opérations du système (installation, seeders, commandes sans
 *   utilisateur) et les tables techniques ne sont pas tracées.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
final class AuditListener
{
    /** Tables techniques : écrans, menus, catalogue de modules, journaux eux-mêmes. */
    private const IGNORED = [AuditEntry::class, Log::class, Menu::class, ModuleView::class, ModuleMigration::class, Module::class, ModuleApp::class];

    /** Champs jamais recopiés dans le journal. */
    private const SECRET = ['password', 'resetTokenHash', 'resetTokenExpiresAt', 'token', 'secret', 'apiKey', 'totpSecret', 'totpRecoveryCodes'];

    /** Champs de service, sans intérêt pour l'audit. */
    private const NOISE = ['updatedAt', 'createdAt', 'updatedBy', 'createdBy', 'passwordChangedAt'];

    /** @var list<array{0: string, 1: object, 2: array<string, array{0: mixed, 1: mixed}>|null, 3: ?string}> */
    private array $pending = [];

    public function __construct(private readonly AuditTrail $trail)
    {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        if (AuditTrail::isSuspended() || !$this->trail->hasUser()) {
            return;
        }
        $uow = $args->getObjectManager()->getUnitOfWork();

        foreach ($uow->getScheduledEntityInsertions() as $entity) {
            if ($this->audited($entity)) {
                $this->pending[] = [AuditTrail::CREATE, $entity, null, null];
            }
        }
        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if ($this->audited($entity) && [] !== ($changes = $this->changes($uow, $entity))) {
                $this->pending[] = [AuditTrail::UPDATE, $entity, $changes, null];
            }
        }
        foreach ($uow->getScheduledEntityDeletions() as $entity) {
            if ($this->audited($entity)) {
                // L'identifiant disparaît avec l'entité : on le garde maintenant.
                $this->pending[] = [AuditTrail::DELETE, $entity, null, method_exists($entity, 'getId') ? (string) $entity->getId() : null];
            }
        }
    }

    public function postFlush(PostFlushEventArgs $args): void
    {
        if ([] === $this->pending) {
            return;
        }
        $pending = $this->pending;
        $this->pending = [];

        foreach ($pending as [$action, $entity, $changes, $deletedId]) {
            $id = $deletedId ?? (method_exists($entity, 'getId') ? (string) $entity->getId() : null);
            $this->trail->record(
                $action,
                (new \ReflectionClass($entity))->getShortName(),
                '' === $id ? null : $id,
                self::label($entity),
                $changes,
                self::companyId($entity),
            );
        }
    }

    /** Société de l'enregistrement, si elle est renseignée (propriété typée parfois non initialisée). */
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

    private function audited(object $entity): bool
    {
        foreach (self::IGNORED as $class) {
            if ($entity instanceof $class) {
                return false;
            }
        }

        return str_starts_with($entity::class, 'App\\') || str_contains($entity::class, '__CG__\\App\\');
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
            is_object($value) => method_exists($value, '__toString') ? (string) $value : $value::class,
            default => $value,
        };
    }

    /** Libellé lisible de l'enregistrement : numéro, référence, nom… */
    private static function label(object $entity): ?string
    {
        foreach (['getNumber', 'getReference', 'getOrderNumber', 'getQuoteNumber', 'getFullName', 'getName', 'getTitle', 'getLabel', 'getEmail', 'getCode', 'getDescription'] as $getter) {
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
