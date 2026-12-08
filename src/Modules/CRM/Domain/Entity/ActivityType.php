<?php

namespace App\Modules\CRM\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Table(name: 'crm_activity_types')]
#[ORM\Entity]
// Unicité par société : l'instance héberge plusieurs sociétés, et un unique
// global empêcherait l'une d'employer une valeur déjà prise par une autre.
// errorPath désignait `[type]`, un champ qui n'existe pas sur cette entité.
#[ORM\UniqueConstraint(name: 'uniq_activity_type_name_company', columns: ['name', 'company_id'])]
#[UniqueEntity(fields: ['name', 'company'], message: 'activity_type.name.already_used', errorPath: 'name', groups: ['Create', 'Update'])]
#[Serializer\Groups(['summary'])]
class ActivityType
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotNull(message: 'activity_type.name.required', groups: ['Default'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected string $name;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $description = null;

    /**
     * Getters and Setters.
     */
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
}
