<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Entity;

use App\Entity\User;
use App\Modules\Discuss\Domain\Enum\MessageKind;
use App\Shared\Behavior\Identifiable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Message d'une conversation : texte, personnes mentionnées, réponse à un
 * autre message, pièces jointes (documents, images, notes vocales),
 * réactions. Modifié ou supprimé par son auteur seulement ; un message
 * supprimé garde sa place (« message supprimé »), sans texte ni fichiers.
 *
 * `changeMark` (horodatage en millisecondes) avance à chaque création,
 * modification, suppression ou réaction : l'écran demande les messages
 * changés depuis sa dernière lecture.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'dsc_messages')]
#[ORM\Index(name: 'idx_dsc_message_channel_change', columns: ['channel_id', 'change_mark'])]
#[ORM\Index(name: 'idx_dsc_message_channel_created', columns: ['channel_id', 'created_at'])]
class Message
{
    use Identifiable;

    public const BODY_MAX = 10000;

    #[ORM\ManyToOne(targetEntity: Channel::class)]
    #[ORM\JoinColumn(name: 'channel_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected ?Channel $channel = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'author_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $author = null;

    #[ORM\Column(name: 'kind', type: Types::STRING, length: 20, enumType: MessageKind::class)]
    protected MessageKind $kind = MessageKind::COMMENT;

    #[ORM\Column(name: 'body', type: Types::TEXT, nullable: true)]
    protected ?string $body = null;

    /** @var list<string> identifiants des personnes mentionnées */
    #[ORM\Column(name: 'mentions', type: Types::JSON)]
    protected array $mentions = [];

    #[ORM\ManyToOne(targetEntity: Message::class)]
    #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Message $parent = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    protected \DateTimeImmutable $createdAt;

    #[ORM\Column(name: 'change_mark', type: Types::BIGINT)]
    protected string|int $changeMark = 0;

    #[ORM\Column(name: 'edited_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $editedAt = null;

    #[ORM\Column(name: 'deleted_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $deletedAt = null;

    /** Épinglé dans la conversation (visible de tous ses membres). */
    #[ORM\Column(name: 'pinned_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $pinnedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'pinned_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $pinnedBy = null;

    /** Message transféré : « auteur d'origine · conversation d'origine ». */
    #[ORM\Column(name: 'forwarded_from', type: Types::STRING, length: 200, nullable: true)]
    protected ?string $forwardedFrom = null;

    /** @var Collection<int, Attachment> */
    #[ORM\OneToMany(targetEntity: Attachment::class, mappedBy: 'message', cascade: ['persist', 'remove'], orphanRemoval: true)]
    protected Collection $attachments;

    /** @var Collection<int, Reaction> */
    #[ORM\OneToMany(targetEntity: Reaction::class, mappedBy: 'message', cascade: ['persist', 'remove'], orphanRemoval: true)]
    protected Collection $reactions;

    public function __construct()
    {
        $this->attachments = new ArrayCollection();
        $this->reactions = new ArrayCollection();
        $this->createdAt = new \DateTimeImmutable();
        $this->changeMark = self::now();
    }

    public function getChannel(): ?Channel
    {
        return $this->channel;
    }

    public function setChannel(?Channel $channel): self
    {
        $this->channel = $channel;

        return $this;
    }

    public function getAuthor(): ?User
    {
        return $this->author;
    }

    public function setAuthor(?User $author): self
    {
        $this->author = $author;

        return $this;
    }

    public function getKind(): MessageKind
    {
        return $this->kind;
    }

    public function setKind(MessageKind $kind): self
    {
        $this->kind = $kind;

        return $this;
    }

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setBody(?string $body): self
    {
        $this->body = $body;

        return $this;
    }

    /** @return list<string> */
    public function getMentions(): array
    {
        return $this->mentions;
    }

    /** @param list<string> $mentions */
    public function setMentions(array $mentions): self
    {
        $this->mentions = array_values(array_unique($mentions));

        return $this;
    }

    public function getParent(): ?Message
    {
        return $this->parent;
    }

    public function setParent(?Message $parent): self
    {
        $this->parent = $parent;

        return $this;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function setCreatedAt(\DateTimeImmutable $at): self
    {
        $this->createdAt = $at;

        return $this;
    }

    public function getChangeMark(): int
    {
        return (int) $this->changeMark;
    }

    /** Signale un changement à ceux qui suivent la conversation. */
    public function touch(): self
    {
        $this->changeMark = max(self::now(), (int) $this->changeMark + 1);

        return $this;
    }

    /** Horodatage courant, en millisecondes. */
    public static function now(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    public function getEditedAt(): ?\DateTimeImmutable
    {
        return $this->editedAt;
    }

    public function setEditedAt(?\DateTimeImmutable $at): self
    {
        $this->editedAt = $at;

        return $this;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function isDeleted(): bool
    {
        return null !== $this->deletedAt;
    }

    public function markDeleted(): self
    {
        $this->deletedAt = new \DateTimeImmutable();
        $this->body = null;
        $this->mentions = [];

        return $this->touch();
    }

    /** @return Collection<int, Attachment> */
    public function getAttachments(): Collection
    {
        return $this->attachments;
    }

    public function addAttachment(Attachment $attachment): self
    {
        if (!$this->attachments->contains($attachment)) {
            $this->attachments->add($attachment);
            $attachment->setMessage($this);
        }

        return $this;
    }

    /** @return Collection<int, Reaction> */
    public function getReactions(): Collection
    {
        return $this->reactions;
    }

    public function getPinnedAt(): ?\DateTimeImmutable
    {
        return $this->pinnedAt;
    }

    public function getPinnedBy(): ?User
    {
        return $this->pinnedBy;
    }

    public function pin(?User $by): self
    {
        $this->pinnedAt = null === $by ? null : new \DateTimeImmutable();
        $this->pinnedBy = $by;

        return $this->touch();
    }

    public function getForwardedFrom(): ?string
    {
        return $this->forwardedFrom;
    }

    public function setForwardedFrom(?string $from): self
    {
        $this->forwardedFrom = null === $from ? null : mb_substr($from, 0, 200);

        return $this;
    }
}
