<?php

declare(strict_types=1);

namespace App\Audit;

use App\Entity\User;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Uid\Uuid;

/**
 * Écriture du journal d'audit.
 *
 * Les entrées partent par la connexion DBAL, hors de l'unité de travail de
 * Doctrine : tracer une écriture ne déclenche pas un nouveau flush, et une
 * entrée n'est jamais modifiée par la suite.
 *
 * `suspend()` met le journal en pause le temps d'une opération du système
 * (dotation d'une société en plan comptable…) qui n'est pas un acte d'utilisateur.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class AuditTrail
{
    public const CREATE = 'create';
    public const UPDATE = 'update';
    public const DELETE = 'delete';
    public const LOGIN = 'login';
    public const LOGIN_FAILED = 'login_failed';
    public const BACKUP = 'backup';
    public const RESTORE = 'restore';

    private static int $suspended = 0;

    public function __construct(
        private readonly Connection $connection,
        private readonly Security $security,
        private readonly RequestStack $requests,
    ) {
    }

    /**
     * @template T
     *
     * @param callable(): T $operation
     *
     * @return T
     */
    public static function suspend(callable $operation): mixed
    {
        ++self::$suspended;
        try {
            return $operation();
        } finally {
            --self::$suspended;
        }
    }

    public static function isSuspended(): bool
    {
        return self::$suspended > 0;
    }

    /**
     * @param array<string, array{0: mixed, 1: mixed}>|null $changes
     */
    public function record(string $action, ?string $entityType = null, ?string $entityId = null, ?string $label = null, ?array $changes = null, ?string $companyId = null, ?string $userLabel = null): void
    {
        $user = $this->security->getUser();
        $request = $this->requests->getMainRequest();

        if (null === $companyId && $user instanceof User) {
            $companyId = $user->getDefaultCompany()?->getId();
        }

        $this->connection->insert('audit_log', [
            'id' => Uuid::v7()->toRfc4122(),
            'occurred_at' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'entity_label' => null === $label ? null : mb_substr($label, 0, 255),
            'changes' => null === $changes || [] === $changes ? null : json_encode($changes, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
            'user_id' => $user instanceof User ? $user->getId() : null,
            'user_label' => mb_substr($userLabel ?? ($user instanceof User ? $user->getEmail() : ($user?->getUserIdentifier() ?? '')), 0, 255) ?: null,
            'company_id' => $companyId,
            'ip_address' => $request?->getClientIp(),
            'route' => null === $request ? (\PHP_SAPI === 'cli' ? 'cli' : null) : mb_substr($request->getMethod().' '.$request->getPathInfo(), 0, 255),
        ]);
    }

    public function hasUser(): bool
    {
        return null !== $this->security->getUser();
    }
}
