<?php

declare(strict_types=1);

namespace App\Modules\CRM\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Enum\CampaignStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Marketing campaign entity.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_campaigns')]
// Unicité par société : l'instance héberge plusieurs sociétés, et un unique
// global empêcherait l'une d'employer une valeur déjà prise par une autre.
#[ORM\UniqueConstraint(name: 'uniq_campaign_name_company', columns: ['name', 'company_id'])]
#[UniqueEntity(fields: ['name', 'company'], message: 'campaign.name.already_used', errorPath: 'name', groups: ['Create', 'Update'])]
class Campaign
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'campaign.name.required', groups: ['Default'])]
    protected string $name;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Serializer\Groups(['details'])]
    protected ?string $description = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'campaign.start_date.required', groups: ['Default'])]
    protected \DateTimeImmutable $startDate;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?\DateTimeImmutable $endDate = null;

    #[ORM\Column(type: Types::STRING, length: 50, nullable: false, enumType: CampaignStatus::class, options: ['default' => CampaignStatus::DRAFT])]
    #[Assert\NotNull(message: 'campaign.status.required', groups: ['Default'])]
    #[Assert\Choice(choices: [CampaignStatus::DRAFT, CampaignStatus::ACTIVE, CampaignStatus::PAUSED, CampaignStatus::COMPLETED], message: 'campaign.status.invalid', groups: ['Create', 'Update'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected CampaignStatus $status;

    #[ORM\ManyToOne(targetEntity: EmailTemplate::class)]
    #[ORM\JoinColumn(nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    protected EmailTemplate $emailTemplate;

    #[ORM\ManyToMany(targetEntity: Contact::class)]
    #[ORM\JoinTable(name: 'crm_campaign_contacts',
        joinColumns: [new ORM\JoinColumn(name: 'campaign_id', referencedColumnName: 'id')],
        inverseJoinColumns: [new ORM\JoinColumn(name: 'contact_id', referencedColumnName: 'id')]
    )]
    #[Serializer\Groups(['details'])]
    protected Collection $targetContacts;

    public function __construct()
    {
        $this->status = CampaignStatus::DRAFT;
        $this->targetContacts = new ArrayCollection();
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getStartDate(): \DateTimeImmutable
    {
        return $this->startDate;
    }

    public function setStartDate(\DateTimeImmutable $startDate): self
    {
        $this->startDate = $startDate;

        return $this;
    }

    public function getEndDate(): ?\DateTimeImmutable
    {
        return $this->endDate;
    }

    public function setEndDate(?\DateTimeImmutable $endDate): self
    {
        $this->endDate = $endDate;

        return $this;
    }

    public function getStatus(): CampaignStatus
    {
        return $this->status;
    }

    public function setStatus(CampaignStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getEmailTemplate(): EmailTemplate
    {
        return $this->emailTemplate;
    }

    public function setEmailTemplate(EmailTemplate $emailTemplate): self
    {
        $this->emailTemplate = $emailTemplate;

        return $this;
    }

    /**
     * @return Collection<int, Contact>
     */
    public function getTargetContacts(): Collection
    {
        return $this->targetContacts;
    }

    public function setTargetContacts(Collection $targetContacts): self
    {
        $this->targetContacts = $targetContacts;

        return $this;
    }

    public function addTargetContact(Contact $contact): self
    {
        if (!$this->targetContacts->contains($contact)) {
            $this->targetContacts->add($contact);
        }

        return $this;
    }

    public function removeTargetContact(Contact $contact): self
    {
        $this->targetContacts->removeElement($contact);

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
