<?php

declare(strict_types=1);

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Note interne du fil d'activité d'une fiche (facture, client, employé…),
 * avec mentions et pièces jointes. La fiche est désignée par sa ressource
 * du moteur (« accounting:customer-invoices ») et son identifiant.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'record_messages')]
#[ORM\Index(name: 'idx_record_messages_record', columns: ['record_id'])]
class RecordMessage
{
    use Identifiable;
    use TimestampableEntity;

    public const BODY_MAX = 10000;

    #[ORM\Column(name: 'resource_key', type: Types::STRING, length: 80)]
    protected string $resourceKey = '';

    #[ORM\Column(name: 'record_id', type: Types::STRING, length: 36)]
    protected string $recordId = '';

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'author_id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $author = null;

    #[ORM\Column(name: 'body', type: Types::TEXT, nullable: true)]
    protected ?string $body = null;

    /** @var list<string> identifiants des utilisateurs mentionnés */
    #[ORM\Column(name: 'mentions', type: Types::JSON)]
    protected array $mentions = [];

    #[ORM\Column(name: 'edited_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    protected ?\DateTimeInterface $editedAt = null;

    /** @var Collection<int, RecordAttachment> */
    #[ORM\OneToMany(targetEntity: RecordAttachment::class, mappedBy: 'message', cascade: ['persist', 'remove'], orphanRemoval: true)]
    protected Collection $attachments;

    public function __construct()
    {
        $this->attachments = new ArrayCollection();
    }

    public function getResourceKey(): string
    {
        return $this->resourceKey;
    }

    public function getRecordId(): string
    {
        return $this->recordId;
    }

    public function setRecord(string $resourceKey, string $recordId): self
    {
        $this->resourceKey = $resourceKey;
        $this->recordId = $recordId;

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

    public function getBody(): ?string
    {
        return $this->body;
    }

    public function setBody(?string $body): self
    {
        $body = null === $body ? null : trim($body);
        $this->body = '' === $body ? null : $body;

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

    public function getEditedAt(): ?\DateTimeInterface
    {
        return $this->editedAt;
    }

    public function setEditedAt(?\DateTimeInterface $editedAt): self
    {
        $this->editedAt = $editedAt;

        return $this;
    }

    /** @return Collection<int, RecordAttachment> */
    public function getAttachments(): Collection
    {
        return $this->attachments;
    }

    public function addAttachment(RecordAttachment $attachment): self
    {
        $attachment->setMessage($this);
        $this->attachments->add($attachment);

        return $this;
    }
}
