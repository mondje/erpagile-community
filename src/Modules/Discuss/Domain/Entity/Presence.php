<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Entity;

use App\Entity\User;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Présence d'une personne : dernier signe de vie (application ouverte) et
 * « Ne pas déranger » jusqu'à une heure donnée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'dsc_presence')]
class Presence
{
    #[ORM\Id]
    #[ORM\OneToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected User $user;

    #[ORM\Column(name: 'last_seen_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $lastSeenAt = null;

    #[ORM\Column(name: 'dnd_until', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $dndUntil = null;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getLastSeenAt(): ?\DateTimeImmutable
    {
        return $this->lastSeenAt;
    }

    public function getDndUntil(): ?\DateTimeImmutable
    {
        return $this->dndUntil;
    }

    public function setDndUntil(?\DateTimeImmutable $until): self
    {
        $this->dndUntil = $until;

        return $this;
    }

    public function isDnd(?\DateTimeImmutable $now = null): bool
    {
        return null !== $this->dndUntil && $this->dndUntil > ($now ?? new \DateTimeImmutable());
    }
}
