<?php

declare(strict_types=1);

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Key of the public API (`X-Api-Key: eak_…`), for another program (website,
 * e-commerce, BI tool, integrator script). The key acts as the user it is
 * attached to: same modules, rights, companies and licences, nothing more. Only
 * the SHA-256 of the key is kept; the key itself is shown once.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'api_keys')]
#[ORM\UniqueConstraint(name: 'uniq_api_keys_hash', columns: ['token_hash'])]
class ApiKey
{
    use Identifiable;

    public const PREFIX = 'eak_';

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $name;

    /** First characters of the key, to recognise it in the list. */
    #[ORM\Column(name: 'hint', type: Types::STRING, length: 16)]
    private string $hint;

    #[ORM\Column(name: 'token_hash', type: Types::STRING, length: 64)]
    private string $tokenHash;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    /** Reading only (GET): writing is refused whatever the user's rights. */
    #[ORM\Column(name: 'read_only', type: Types::BOOLEAN, options: ['default' => false])]
    private bool $readOnly;

    #[ORM\Column(name: 'expires_at', type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'last_used_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastUsedAt = null;

    #[ORM\Column(name: 'revoked_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $revokedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    public function __construct(string $name, string $token, User $user, bool $readOnly, ?\DateTimeImmutable $expiresAt, ?User $createdBy)
    {
        $this->name = $name;
        $this->hint = substr($token, 0, 12);
        $this->tokenHash = self::hash($token);
        $this->user = $user;
        $this->readOnly = $readOnly;
        $this->expiresAt = $expiresAt;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
    }

    /** New random key: eak_ + 32 random bytes in base64url. */
    public static function generate(): string
    {
        return self::PREFIX.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    public static function hash(string $token): string
    {
        return hash('sha256', $token);
    }

    public function isUsable(\DateTimeImmutable $now): bool
    {
        return null === $this->revokedAt && (null === $this->expiresAt || $now->setTime(0, 0) <= $this->expiresAt);
    }

    public function revoke(): void
    {
        $this->revokedAt ??= new \DateTimeImmutable();
    }

    public function touch(\DateTimeImmutable $now): void
    {
        $this->lastUsedAt = $now;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getHint(): string
    {
        return $this->hint;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function isReadOnly(): bool
    {
        return $this->readOnly;
    }

    public function getExpiresAt(): ?\DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getLastUsedAt(): ?\DateTimeImmutable
    {
        return $this->lastUsedAt;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function getCreatedBy(): ?User
    {
        return $this->createdBy;
    }
}
