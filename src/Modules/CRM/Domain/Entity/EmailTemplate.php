<?php

declare(strict_types=1);

namespace App\Modules\CRM\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Email template for marketing campaigns.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_email_templates')]
// Unicité par société : l'instance héberge plusieurs sociétés, et un unique
// global empêcherait l'une d'employer une valeur déjà prise par une autre.
#[ORM\UniqueConstraint(name: 'uniq_email_template_name_company', columns: ['name', 'company_id'])]
#[UniqueEntity(fields: ['name', 'company'], message: 'email_template.name.already_used', errorPath: 'name', groups: ['Create', 'Update'])]
class EmailTemplate
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'email_template.name.required', groups: ['Default'])]
    protected string $name;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'email_template.subject.required', groups: ['Default'])]
    protected string $subject;

    #[ORM\Column(type: Types::TEXT, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'email_template.body.required', groups: ['Default'])]
    protected string $body;

    public function __construct()
    {
    }

    // Getters and Setters
    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getSubject(): string
    {
        return $this->subject;
    }

    public function setSubject(string $subject): self
    {
        $this->subject = $subject;

        return $this;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function setBody(string $body): self
    {
        $this->body = $body;

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
