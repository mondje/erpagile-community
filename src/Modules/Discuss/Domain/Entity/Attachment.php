<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Entity;

use App\Modules\Discuss\Domain\Enum\AttachmentKind;
use App\Shared\Behavior\Identifiable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Pièce jointe d'un message : document, image ou note vocale. Le fichier est
 * rangé hors du dossier public (`uploads/private/discuss`) et ne se lit qu'à
 * travers l'API, par un membre de la conversation.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'dsc_attachments')]
class Attachment
{
    use Identifiable;

    #[ORM\ManyToOne(targetEntity: Message::class, inversedBy: 'attachments')]
    #[ORM\JoinColumn(name: 'message_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected ?Message $message = null;

    #[ORM\Column(name: 'kind', type: Types::STRING, length: 20, enumType: AttachmentKind::class)]
    protected AttachmentKind $kind = AttachmentKind::FILE;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 255)]
    protected string $name = '';

    #[ORM\Column(name: 'mime_type', type: Types::STRING, length: 120)]
    protected string $mimeType = 'application/octet-stream';

    #[ORM\Column(name: 'size', type: Types::INTEGER)]
    protected int $size = 0;

    /** Chemin relatif au dossier des fichiers privés de la discussion. */
    #[ORM\Column(name: 'path', type: Types::STRING, length: 255)]
    protected string $path = '';

    /** Durée d'une note vocale, en secondes. */
    #[ORM\Column(name: 'duration', type: Types::INTEGER, nullable: true)]
    protected ?int $duration = null;

    public function getMessage(): ?Message
    {
        return $this->message;
    }

    public function setMessage(?Message $message): self
    {
        $this->message = $message;

        return $this;
    }

    public function getKind(): AttachmentKind
    {
        return $this->kind;
    }

    public function setKind(AttachmentKind $kind): self
    {
        $this->kind = $kind;

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function setMimeType(string $mimeType): self
    {
        $this->mimeType = $mimeType;

        return $this;
    }

    public function getSize(): int
    {
        return $this->size;
    }

    public function setSize(int $size): self
    {
        $this->size = $size;

        return $this;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function setPath(string $path): self
    {
        $this->path = $path;

        return $this;
    }

    public function getDuration(): ?int
    {
        return $this->duration;
    }

    public function setDuration(?int $duration): self
    {
        $this->duration = $duration;

        return $this;
    }
}
