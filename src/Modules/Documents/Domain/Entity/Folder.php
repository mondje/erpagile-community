<?php

declare(strict_types=1);

namespace App\Modules\Documents\Domain\Entity;

use App\Entity\User;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Dossier de documents d'une société, en arborescence. Un dossier privé
 * n'est visible que de son propriétaire (et des administrateurs).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'doc_folders')]
#[ORM\Index(name: 'idx_doc_folder_parent', columns: ['company_id', 'parent_id'])]
class Folder
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 120)]
    protected string $name = '';

    #[ORM\Column(name: 'description', type: Types::STRING, length: 255, nullable: true)]
    protected ?string $description = null;

    #[ORM\ManyToOne(targetEntity: self::class)]
    #[ORM\JoinColumn(name: 'parent_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    protected ?Folder $parent = null;

    #[ORM\Column(name: 'private', type: Types::BOOLEAN)]
    protected bool $private = false;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'owner_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $owner = null;

    /** Clé du dossier créé à l'installation (« general », « contracts »…), pour le retrouver. */
    #[ORM\Column(name: 'system_key', type: Types::STRING, length: 40, nullable: true)]
    protected ?string $systemKey = null;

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

    public function getParent(): ?Folder
    {
        return $this->parent;
    }

    public function setParent(?Folder $parent): self
    {
        $this->parent = $parent;

        return $this;
    }

    public function isPrivate(): bool
    {
        return $this->private;
    }

    public function setPrivate(bool $private): self
    {
        $this->private = $private;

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

    public function getSystemKey(): ?string
    {
        return $this->systemKey;
    }

    public function setSystemKey(?string $key): self
    {
        $this->systemKey = $key;

        return $this;
    }

    /** Ce dossier est-il celui-ci ou l'un de ses descendants ? (déplacement sans boucle) */
    public function isWithin(Folder $other): bool
    {
        for ($node = $this, $guard = 0; null !== $node && $guard < 64; $node = $node->getParent(), ++$guard) {
            if ($node->getId() === $other->getId()) {
                return true;
            }
        }

        return false;
    }
}
