<?php

declare(strict_types=1);

namespace App\Modules\Documents\Domain\Entity;

use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Lien de partage d'un document avec une personne extérieure : jeton
 * aléatoire montré une seule fois (seule son empreinte est gardée), date
 * d'expiration obligatoire, révocable, téléchargements comptés.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'doc_share_links')]
class ShareLink
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;

    #[ORM\ManyToOne(targetEntity: Document::class)]
    #[ORM\JoinColumn(name: 'document_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected Document $document;

    #[ORM\Column(name: 'token_hash', type: Types::STRING, length: 64, unique: true)]
    protected string $tokenHash;

    #[ORM\Column(name: 'expires_at', type: Types::DATE_IMMUTABLE)]
    protected \DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'revoked_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $revokedAt = null;

    #[ORM\Column(name: 'downloads', type: Types::INTEGER)]
    protected int $downloads = 0;

    #[ORM\Column(name: 'last_download_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $lastDownloadAt = null;

    #[ORM\Column(name: 'note', type: Types::STRING, length: 120, nullable: true)]
    protected ?string $note = null;

    public function __construct(Document $document, string $tokenHash, \DateTimeImmutable $expiresAt)
    {
        $this->document = $document;
        $this->tokenHash = $tokenHash;
        $this->expiresAt = $expiresAt;
    }

    public function getDocument(): Document
    {
        return $this->document;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getRevokedAt(): ?\DateTimeImmutable
    {
        return $this->revokedAt;
    }

    public function revoke(): self
    {
        $this->revokedAt ??= new \DateTimeImmutable();

        return $this;
    }

    public function getDownloads(): int
    {
        return $this->downloads;
    }

    public function getLastDownloadAt(): ?\DateTimeImmutable
    {
        return $this->lastDownloadAt;
    }

    public function countDownload(): self
    {
        ++$this->downloads;
        $this->lastDownloadAt = new \DateTimeImmutable();

        return $this;
    }

    public function getNote(): ?string
    {
        return $this->note;
    }

    public function setNote(?string $note): self
    {
        $this->note = $note;

        return $this;
    }

    /** Utilisable aujourd'hui (non révoqué, non expiré, document non archivé) ? */
    public function isUsable(\DateTimeImmutable $today): bool
    {
        return null === $this->revokedAt && $this->expiresAt->format('Y-m-d') >= $today->format('Y-m-d') && !$this->document->isArchived();
    }
}
