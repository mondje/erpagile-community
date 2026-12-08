<?php

declare(strict_types=1);

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Entrée du journal d'audit : qui a fait quoi, quand, sur quel enregistrement,
 * et ce qui a changé. Écrite par App\Audit\AuditTrail, jamais modifiée ni
 * supprimée par l'API (seule la purge de rétention en retire).
 *
 * L'utilisateur et la société sont gardés par identifiant et libellé, sans clé
 * étrangère : la trace survit à la suppression d'un compte.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'audit_log')]
#[ORM\Index(name: 'idx_audit_occurred', columns: ['occurred_at'])]
#[ORM\Index(name: 'idx_audit_entity', columns: ['entity_type', 'entity_id'])]
#[ORM\Index(name: 'idx_audit_company', columns: ['company_id'])]
#[ORM\Index(name: 'idx_audit_user', columns: ['user_id'])]
class AuditEntry
{
    use Identifiable;

    #[ORM\Column(name: 'occurred_at', type: Types::DATETIME_IMMUTABLE)]
    #[Groups(['summary', 'details'])]
    protected \DateTimeImmutable $occurredAt;

    #[ORM\Column(name: 'action', type: Types::STRING, length: 30)]
    #[Groups(['summary', 'details'])]
    protected string $action = '';

    #[ORM\Column(name: 'entity_type', type: Types::STRING, length: 80, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $entityType = null;

    #[ORM\Column(name: 'entity_id', type: Types::STRING, length: 64, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $entityId = null;

    #[ORM\Column(name: 'entity_label', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $entityLabel = null;

    /** @var array<string, array{0: mixed, 1: mixed}>|null champ => [avant, après] */
    #[ORM\Column(name: 'changes', type: Types::JSON, nullable: true)]
    #[Groups(['details'])]
    protected ?array $changes = null;

    #[ORM\Column(name: 'user_id', type: Types::STRING, length: 64, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $userId = null;

    #[ORM\Column(name: 'user_label', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $userLabel = null;

    #[ORM\Column(name: 'company_id', type: Types::STRING, length: 64, nullable: true)]
    protected ?string $companyId = null;

    #[ORM\Column(name: 'ip_address', type: Types::STRING, length: 45, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $ipAddress = null;

    #[ORM\Column(name: 'route', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['details'])]
    protected ?string $route = null;

    public function getOccurredAt(): \DateTimeImmutable
    {
        return $this->occurredAt;
    }

    public function getAction(): string
    {
        return $this->action;
    }

    public function getEntityType(): ?string
    {
        return $this->entityType;
    }

    public function getEntityId(): ?string
    {
        return $this->entityId;
    }

    public function getEntityLabel(): ?string
    {
        return $this->entityLabel;
    }

    /** @return array<string, array{0: mixed, 1: mixed}>|null */
    public function getChanges(): ?array
    {
        return $this->changes;
    }

    public function getUserId(): ?string
    {
        return $this->userId;
    }

    public function getUserLabel(): ?string
    {
        return $this->userLabel;
    }

    public function getCompanyId(): ?string
    {
        return $this->companyId;
    }

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function getRoute(): ?string
    {
        return $this->route;
    }

    /** « status : draft → posted ; total : 0 → 826000 », pour la lecture à l'écran. */
    #[Groups(['summary', 'details'])]
    public function getSummary(): ?string
    {
        if (empty($this->changes)) {
            return null;
        }

        $parts = [];
        foreach ($this->changes as $field => [$before, $after]) {
            $parts[] = sprintf('%s : %s → %s', $field, self::show($before), self::show($after));
        }

        return implode(' ; ', $parts);
    }

    private static function show(mixed $value): string
    {
        return match (true) {
            null === $value, '' === $value => '∅',
            is_bool($value) => $value ? '✓' : '✗',
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE) ?: '…',
            default => mb_strimwidth((string) $value, 0, 80, '…'),
        };
    }
}
