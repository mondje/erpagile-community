<?php

namespace App\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'notes')]
#[Serializer\Groups(['summary', 'details'])]
class Note
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: 'text')]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'note.content.required', groups: ['Default'])]
    protected string $content;

    #[ORM\Column(name: 'related_entity_class', type: 'string', length: 255)]
    #[Assert\NotNull(message: 'note.related_entity_class.required', groups: ['Default'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected string $relatedEntityClass;

    #[ORM\Column(name: 'related_entity_id', type: 'uuid_binary_ordered_time')]
    #[Assert\NotNull(message: 'note.related_entity_id.required', groups: ['Default'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected string $relatedEntityId;

    public function getContent(): string
    {
        return $this->content;
    }

    public function setContent(string $content): self
    {
        $this->content = $content;

        return $this;
    }

    public function getRelatedEntityClass(): string
    {
        return $this->relatedEntityClass;
    }

    public function setRelatedEntityClass(string $relatedEntityClass): self
    {
        $this->relatedEntityClass = $relatedEntityClass;

        return $this;
    }

    public function getRelatedEntityId(): string
    {
        return $this->relatedEntityId;
    }

    public function setRelatedEntityId(string $relatedEntityId): self
    {
        $this->relatedEntityId = $relatedEntityId;

        return $this;
    }
}
