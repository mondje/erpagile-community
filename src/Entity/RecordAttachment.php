<?php

declare(strict_types=1);

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Pièce jointe d'une note du fil d'activité, rangée hors du dossier public.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'record_attachments')]
class RecordAttachment
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: RecordMessage::class, inversedBy: 'attachments')]
    #[ORM\JoinColumn(name: 'message_id', nullable: false, onDelete: 'CASCADE')]
    protected ?RecordMessage $message = null;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 200)]
    protected string $name = '';

    #[ORM\Column(name: 'mime_type', type: Types::STRING, length: 120)]
    protected string $mimeType = 'application/octet-stream';

    #[ORM\Column(name: 'size', type: Types::INTEGER)]
    protected int $size = 0;

    #[ORM\Column(name: 'path', type: Types::STRING, length: 120)]
    protected string $path = '';

    #[ORM\Column(name: 'image', type: Types::BOOLEAN, options: ['default' => false])]
    protected bool $image = false;

    public function getMessage(): ?RecordMessage
    {
        return $this->message;
    }

    public function setMessage(?RecordMessage $message): self
    {
        $this->message = $message;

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

    public function isImage(): bool
    {
        return $this->image;
    }

    public function setImage(bool $image): self
    {
        $this->image = $image;

        return $this;
    }
}
