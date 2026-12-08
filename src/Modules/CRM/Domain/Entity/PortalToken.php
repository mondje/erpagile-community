<?php

declare(strict_types=1);

namespace App\Modules\CRM\Domain\Entity;

use App\Shared\Behavior\Identifiable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Jeton du portail : lien de connexion (à usage unique, court) ou session
 * (30 jours). Seule l'empreinte SHA-256 est gardée ; le jeton n'existe que
 * dans l'email ou dans le navigateur du client.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_portal_tokens')]
#[ORM\Index(name: 'idx_crm_portal_token_expiry', columns: ['expires_at'])]
class PortalToken
{
    use Identifiable;

    public const LOGIN = 'login';
    public const SESSION = 'session';

    #[ORM\ManyToOne(targetEntity: PortalAccess::class)]
    #[ORM\JoinColumn(name: 'access_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected PortalAccess $access;

    #[ORM\Column(name: 'kind', type: Types::STRING, length: 10)]
    protected string $kind;

    #[ORM\Column(name: 'token_hash', type: Types::STRING, length: 64, unique: true)]
    protected string $tokenHash;

    #[ORM\Column(name: 'expires_at', type: Types::DATETIME_IMMUTABLE)]
    protected \DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'used_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $usedAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    protected \DateTimeImmutable $createdAt;

    public function __construct(PortalAccess $access, string $kind, string $tokenHash, \DateTimeImmutable $expiresAt)
    {
        $this->access = $access;
        $this->kind = $kind;
        $this->tokenHash = $tokenHash;
        $this->expiresAt = $expiresAt;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getAccess(): PortalAccess
    {
        return $this->access;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getUsedAt(): ?\DateTimeImmutable
    {
        return $this->usedAt;
    }

    public function markUsed(): void
    {
        $this->usedAt = new \DateTimeImmutable();
    }

    public function isValid(string $kind, \DateTimeImmutable $now): bool
    {
        return $this->kind === $kind && $this->expiresAt > $now && (self::SESSION === $kind || null === $this->usedAt);
    }
}
