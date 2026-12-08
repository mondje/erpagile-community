<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Entity;

use App\Entity\User;
use App\Modules\Discuss\Domain\Enum\ChannelKind;
use App\Modules\Discuss\Domain\Enum\MemberRole;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Conversation : canal public (tout utilisateur peut le rejoindre), canal
 * privé (sur invitation) ou messages directs entre deux personnes ou un petit
 * groupe. Les conversations appartiennent à l'installation, pas à une
 * société : on discute entre collègues de toutes les sociétés.
 *
 * Messages directs : `directKey` (identifiants des membres triés) rend la
 * conversation unique pour un même groupe de personnes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'dsc_channels')]
#[ORM\Index(name: 'idx_dsc_channel_last', columns: ['last_message_at'])]
class Channel
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;

    public const NAME_MAX = 80;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 80, nullable: true)]
    protected ?string $name = null;

    #[ORM\Column(name: 'description', type: Types::STRING, length: 255, nullable: true)]
    protected ?string $description = null;

    #[ORM\Column(name: 'kind', type: Types::STRING, length: 20, enumType: ChannelKind::class)]
    protected ChannelKind $kind = ChannelKind::PUBLIC;

    #[ORM\Column(name: 'direct_key', type: Types::STRING, length: 255, unique: true, nullable: true)]
    protected ?string $directKey = null;

    #[ORM\Column(name: 'archived', type: Types::BOOLEAN)]
    protected bool $archived = false;

    #[ORM\Column(name: 'last_message_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $lastMessageAt = null;

    /** @var Collection<int, ChannelMember> */
    #[ORM\OneToMany(targetEntity: ChannelMember::class, mappedBy: 'channel', cascade: ['persist', 'remove'], orphanRemoval: true)]
    protected Collection $members;

    public function __construct()
    {
        $this->members = new ArrayCollection();
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getKind(): ChannelKind
    {
        return $this->kind;
    }

    public function setKind(ChannelKind $kind): self
    {
        $this->kind = $kind;

        return $this;
    }

    public function isDirect(): bool
    {
        return ChannelKind::DIRECT === $this->kind;
    }

    public function getDirectKey(): ?string
    {
        return $this->directKey;
    }

    public function setDirectKey(?string $directKey): self
    {
        $this->directKey = $directKey;

        return $this;
    }

    public function isArchived(): bool
    {
        return $this->archived;
    }

    public function setArchived(bool $archived): self
    {
        $this->archived = $archived;

        return $this;
    }

    public function getLastMessageAt(): ?\DateTimeImmutable
    {
        return $this->lastMessageAt;
    }

    public function setLastMessageAt(?\DateTimeImmutable $at): self
    {
        $this->lastMessageAt = $at;

        return $this;
    }

    /** @return Collection<int, ChannelMember> */
    public function getMembers(): Collection
    {
        return $this->members;
    }

    public function memberOf(User $user): ?ChannelMember
    {
        foreach ($this->members as $member) {
            if ($member->getUser()?->getId() === $user->getId()) {
                return $member;
            }
        }

        return null;
    }

    public function addMember(User $user, MemberRole $role = MemberRole::MEMBER): ChannelMember
    {
        $member = $this->memberOf($user);
        if (null === $member) {
            $member = (new ChannelMember())->setChannel($this)->setUser($user)->setRole($role);
            $this->members->add($member);
        }

        return $member;
    }

    public function removeMember(ChannelMember $member): void
    {
        $this->members->removeElement($member);
    }

    /** Clé d'une conversation directe : identifiants des personnes, triés. */
    public static function directKeyOf(array $users): string
    {
        $ids = array_unique(array_map(static fn (User $u): string => (string) $u->getId(), $users));
        sort($ids);

        return implode(',', $ids);
    }
}
