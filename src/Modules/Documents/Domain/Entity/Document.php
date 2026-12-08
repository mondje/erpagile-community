<?php

declare(strict_types=1);

namespace App\Modules\Documents\Domain\Entity;

use App\Entity\User;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Document rangé dans un dossier : nom, étiquettes, description, fiche liée
 * (facultative), versions successives du fichier. Le fichier affiché est la
 * dernière version ; les précédentes restent téléchargeables et
 * restaurables. Archivé = hors des listes, jamais perdu.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'doc_documents')]
#[ORM\Index(name: 'idx_doc_document_folder', columns: ['company_id', 'folder_id', 'archived'])]
#[ORM\Index(name: 'idx_doc_document_record', columns: ['record_key', 'record_id'])]
class Document
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: Folder::class)]
    #[ORM\JoinColumn(name: 'folder_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    protected Folder $folder;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 200)]
    protected string $name = '';

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    protected ?string $description = null;

    /** @var list<string> */
    #[ORM\Column(name: 'tags', type: Types::JSON)]
    protected array $tags = [];

    /** Étiquettes en minuscules, « |a|b| », pour la recherche et le filtre (la colonne JSON ne se compare pas en DQL). */
    #[ORM\Column(name: 'tag_index', type: Types::STRING, length: 600)]
    protected string $tagIndex = '';

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'owner_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $owner = null;

    #[ORM\Column(name: 'mime_type', type: Types::STRING, length: 120)]
    protected string $mimeType = 'application/octet-stream';

    #[ORM\Column(name: 'size', type: Types::BIGINT)]
    protected string $size = '0';

    #[ORM\Column(name: 'version_count', type: Types::INTEGER)]
    protected int $versionCount = 0;

    #[ORM\Column(name: 'archived', type: Types::BOOLEAN)]
    protected bool $archived = false;

    #[ORM\Column(name: 'record_key', type: Types::STRING, length: 80, nullable: true)]
    protected ?string $recordKey = null;

    #[ORM\Column(name: 'record_id', type: Types::STRING, length: 36, nullable: true)]
    protected ?string $recordId = null;

    #[ORM\Column(name: 'record_label', type: Types::STRING, length: 255, nullable: true)]
    protected ?string $recordLabel = null;

    /** @var Collection<int, DocumentVersion> */
    #[ORM\OneToMany(targetEntity: DocumentVersion::class, mappedBy: 'document', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['number' => 'DESC'])]
    protected Collection $versions;

    public function __construct(Folder $folder)
    {
        $this->folder = $folder;
        $this->versions = new ArrayCollection();
    }

    public function getFolder(): Folder
    {
        return $this->folder;
    }

    public function setFolder(Folder $folder): self
    {
        $this->folder = $folder;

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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    /** @return list<string> */
    public function getTags(): array
    {
        return $this->tags;
    }

    /** @param list<string> $tags */
    public function setTags(array $tags): self
    {
        $clean = [];
        foreach ($tags as $tag) {
            $tag = mb_substr(trim((string) preg_replace('/\s+/u', ' ', (string) $tag)), 0, 40);
            if ('' !== $tag && !in_array(mb_strtolower($tag), array_map('mb_strtolower', $clean), true)) {
                $clean[] = $tag;
            }
        }
        $this->tags = array_slice($clean, 0, 12);
        $this->tagIndex = [] === $this->tags ? '' : '|'.implode('|', array_map(static fn (string $t) => mb_strtolower(str_replace('|', ' ', $t)), $this->tags)).'|';

        return $this;
    }

    public function getOwner(): ?User
    {
        return $this->owner;
    }

    public function setOwner(?User $owner): self
    {
        $this->owner = $owner;

        return $this;
    }

    public function getMimeType(): string
    {
        return $this->mimeType;
    }

    public function getSize(): int
    {
        return (int) $this->size;
    }

    public function getVersionCount(): int
    {
        return $this->versionCount;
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

    public function getRecordKey(): ?string
    {
        return $this->recordKey;
    }

    public function getRecordId(): ?string
    {
        return $this->recordId;
    }

    public function getRecordLabel(): ?string
    {
        return $this->recordLabel;
    }

    public function setRecord(?string $key, ?string $id, ?string $label): self
    {
        $this->recordKey = $key;
        $this->recordId = null === $key ? null : $id;
        $this->recordLabel = null === $key || null === $label ? null : mb_substr($label, 0, 255);

        return $this;
    }

    /** @return Collection<int, DocumentVersion> */
    public function getVersions(): Collection
    {
        return $this->versions;
    }

    /** Dernière version (le fichier courant). */
    public function current(): ?DocumentVersion
    {
        $best = null;
        foreach ($this->versions as $version) {
            if (null === $best || $version->getNumber() > $best->getNumber()) {
                $best = $version;
            }
        }

        return $best;
    }

    /** Ajoute une version : elle devient le fichier courant. */
    public function addVersion(DocumentVersion $version): self
    {
        $version->attach($this, $this->versionCount + 1);
        $this->versions->add($version);
        $this->versionCount = $version->getNumber();
        $this->mimeType = $version->getMimeType();
        $this->size = (string) $version->getSize();

        return $this;
    }
}
