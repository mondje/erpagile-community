<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Entity;

use App\Entity\User;
use App\Modules\Discuss\Domain\Enum\MemberRole;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

/**
 * Membre d'une conversation : rôle, dernier message lu (non lus), sourdine.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'dsc_members')]
#[ORM\UniqueConstraint(name: 'uniq_dsc_member', columns: ['channel_id', 'user_id'])]
class ChannelMember
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: Channel::class, inversedBy: 'members')]
    #[ORM\JoinColumn(name: 'channel_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected ?Channel $channel = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected ?User $user = null;

    #[ORM\Column(name: 'role', type: Types::STRING, length: 20, enumType: MemberRole::class)]
    protected MemberRole $role = MemberRole::MEMBER;

    #[ORM\Column(name: 'last_read_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $lastReadAt = null;

    /** Dernier message lu (identifiants ordonnés dans le temps) : les suivants sont non lus. */
    #[ORM\Column(name: 'last_read_message_id', type: 'uuid', nullable: true)]
    protected ?Uuid $lastReadMessageId = null;

    #[ORM\Column(name: 'muted', type: Types::BOOLEAN)]
    protected bool $muted = false;

    public function getChannel(): ?Channel
    {
        return $this->channel;
    }

    public function setChannel(?Channel $channel): self
    {
        $this->channel = $channel;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getRole(): MemberRole
    {
        return $this->role;
    }

    public function setRole(MemberRole $role): self
    {
        $this->role = $role;

        return $this;
    }

    public function isOwner(): bool
    {
        return MemberRole::OWNER === $this->role;
    }

    public function getLastReadAt(): ?\DateTimeImmutable
    {
        return $this->lastReadAt;
    }

    public function setLastReadAt(?\DateTimeImmutable $at): self
    {
        $this->lastReadAt = $at;

        return $this;
    }

    public function getLastReadMessageId(): ?Uuid
    {
        return $this->lastReadMessageId;
    }

    public function setLastReadMessageId(?Uuid $id): self
    {
        $this->lastReadMessageId = $id;

        return $this;
    }

    public function isMuted(): bool
    {
        return $this->muted;
    }

    public function setMuted(bool $muted): self
    {
        $this->muted = $muted;

        return $this;
    }
}
