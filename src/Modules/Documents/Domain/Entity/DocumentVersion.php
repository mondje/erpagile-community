<?php

declare(strict_types=1);

namespace App\Modules\Documents\Domain\Entity;

use App\Entity\User;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Version d'un document : fichier rangé sous `uploads/private/documents`
 * (nom tiré au hasard), empreinte SHA-256, auteur, commentaire.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'doc_versions')]
#[ORM\UniqueConstraint(name: 'uniq_doc_version', columns: ['document_id', 'number'])]
class DocumentVersion
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: Document::class, inversedBy: 'versions')]
    #[ORM\JoinColumn(name: 'document_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected ?Document $document = null;

    #[ORM\Column(name: 'number', type: Types::INTEGER)]
    protected int $number = 1;

    #[ORM\Column(name: 'file_name', type: Types::STRING, length: 200)]
    protected string $fileName = '';

    #[ORM\Column(name: 'mime_type', type: Types::STRING, length: 120)]
    protected string $mimeType = 'application/octet-stream';

    #[ORM\Column(name: 'size', type: Types::BIGINT)]
    protected string $size = '0';

    #[ORM\Column(name: 'path', type: Types::STRING, length: 255)]
    protected string $path = '';

    #[ORM\Column(name: 'sha256', type: Types::STRING, length: 64)]
    protected string $sha256 = '';

    #[ORM\Column(name: 'comment', type: Types::STRING, length: 255, nullable: true)]
    protected ?string $comment = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'uploaded_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $uploadedBy = null;

    public function __construct(string $fileName, string $mimeType, int $size, string $path, string $sha256)
    {
        $this->fileName = $fileName;
        $this->mimeType = $mimeType;
        $this->size = (string) $size;
        $this->path = $path;
        $this->sha256 = $sha256;
    }

    /** @internal par Document::addVersion() */
    public function attach(Document $document, int $number): void
    {
        $this->document = $document;
        $this->number = $number;
    }

    public function getDocument(): ?Document
    {
        return $this->document;
    }

    public function getNumber(): int
    {
        return $this->number;
    }

    public function getFileName(): string
    {
        return $this->fileName;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return (int) $this->size;
    }

    public function getPath(): string
    {
        return $this->path;
    }

    public function getSha256(): string
    {
        return $this->sha256;
    }

    public function getComment(): ?string
    {
        return $this->comment;
    }

    public function setComment(?string $comment): self
    {
        $this->comment = $comment;

        return $this;
    }

    public function getUploadedBy(): ?User
    {
        return $this->uploadedBy;
    }

    public function setUploadedBy(?User $user): self
    {
        $this->uploadedBy = $user;

        return $this;
    }
}
