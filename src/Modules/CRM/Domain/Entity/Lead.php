<?php

namespace App\Modules\CRM\Domain\Entity;

use App\Doctrine\Type\NumericFloatType;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Enum\LeadStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Lead entity for CRM module.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_leads')]
// Le pipeline se lit par statut et se trie par score : ces index existaient en
// base sans être déclarés, et la synchronisation du schéma les supprimait.
// Unicité par société : l'instance héberge plusieurs sociétés, et un unique
// global empêcherait l'une d'employer une valeur déjà prise par une autre.
#[ORM\UniqueConstraint(name: 'uniq_lead_email_company', columns: ['email', 'company_id'])]
#[ORM\UniqueConstraint(name: 'uniq_lead_phone_company', columns: ['phone', 'company_id'])]
#[ORM\UniqueConstraint(name: 'uniq_lead_phone2_company', columns: ['phone2', 'company_id'])]
#[UniqueEntity(fields: ['email', 'company'], message: 'lead.email.already_used', errorPath: 'email', groups: ['Create', 'Update'])]
#[ORM\Index(name: 'idx_crm_leads_status', columns: ['status'])]
#[ORM\Index(name: 'idx_crm_leads_score', columns: ['score'])]
class Lead
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'lead.first_name.required', groups: ['Default'])]
    protected string $firstName;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'lead.last_name.required', groups: ['Default'])]
    protected string $lastName;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Email(message: 'lead.email.invalid')]
    #[Assert\NotNull(message: 'lead.email.required', groups: ['Default'])]
    protected string $email;

    #[ORM\Column(type: Types::STRING, length: 20, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $phone = null;

    #[ORM\Column(type: Types::STRING, length: 20, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $phone2 = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $jobTitle = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $website = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Serializer\Groups(['details'])]
    protected ?string $description = null;

    #[ORM\Column(type: Types::STRING, length: 50, nullable: false, enumType: LeadStatus::class, options: ['default' => LeadStatus::NEW])]
    #[Assert\NotNull(message: 'lead.status.required', groups: ['Default'])]
    #[Assert\Choice(choices: [LeadStatus::NEW, LeadStatus::CONTACTED, LeadStatus::QUALIFIED, LeadStatus::UNQUALIFIED, LeadStatus::CONVERTED], message: 'lead.status.invalid', groups: ['Create', 'Update'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected LeadStatus $status;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $source = null; // e.g., website, referral, cold call, etc.

    #[ORM\Column(type: NumericFloatType::NAME, precision: 10, scale: 2, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?float $estimatedValue = null; // Estimated deal value

    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?\DateTimeImmutable $expectedCloseDate = null;

    #[ORM\Column(type: Types::INTEGER, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?int $score = null; // Lead score (0-100)

    #[ORM\ManyToOne(targetEntity: Contact::class, inversedBy: 'leads')]
    #[ORM\JoinColumn(nullable: true)]
    protected ?Contact $contact = null;

    #[ORM\ManyToOne(targetEntity: Customer::class, inversedBy: 'leads')]
    #[ORM\JoinColumn(nullable: true)]
    protected ?Customer $customer = null;

    #[ORM\OneToMany(targetEntity: CustomerInteraction::class, mappedBy: 'lead', cascade: ['persist', 'remove'], orphanRemoval: true)]
    protected Collection $interactions;

    public function __construct()
    {
        $this->status = LeadStatus::NEW;
        $this->interactions = new ArrayCollection();
    }

    // Getters and Setters
    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): self
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): self
    {
        $this->lastName = $lastName;

        return $this;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->email = $email;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): self
    {
        $this->phone = $phone;

        return $this;
    }

    public function getPhone2(): ?string
    {
        return $this->phone2;
    }

    public function setPhone2(?string $phone2): self
    {
        $this->phone2 = $phone2;

        return $this;
    }

    public function getJobTitle(): ?string
    {
        return $this->jobTitle;
    }

    public function setJobTitle(?string $jobTitle): self
    {
        $this->jobTitle = $jobTitle;

        return $this;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function setWebsite(?string $website): self
    {
        $this->website = $website;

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

    public function getStatus(): LeadStatus
    {
        return $this->status;
    }

    public function setStatus(LeadStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function setSource(?string $source): self
    {
        $this->source = $source;

        return $this;
    }

    public function getEstimatedValue(): ?float
    {
        return $this->estimatedValue;
    }

    public function setEstimatedValue(?float $estimatedValue): self
    {
        $this->estimatedValue = $estimatedValue;

        return $this;
    }

    public function getExpectedCloseDate(): ?\DateTimeImmutable
    {
        return $this->expectedCloseDate;
    }

    public function setExpectedCloseDate(?\DateTimeImmutable $expectedCloseDate): self
    {
        $this->expectedCloseDate = $expectedCloseDate;

        return $this;
    }

    public function getScore(): ?int
    {
        return $this->score;
    }

    public function setScore(?int $score): self
    {
        $this->score = $score;

        return $this;
    }

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function setContact(?Contact $contact): self
    {
        $this->contact = $contact;

        return $this;
    }

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function setCustomer(?Customer $customer): self
    {
        $this->customer = $customer;

        return $this;
    }

    public function getFullName(): string
    {
        return $this->firstName.' '.$this->lastName;
    }

    /**
     * @return Collection<int, CustomerInteraction>
     */
    public function getInteractions(): Collection
    {
        return $this->interactions;
    }

    public function setInteractions(CustomerInteraction $interaction): self
    {
        if (!$this->interactions->contains($interaction)) {
            $this->interactions[] = $interaction;
            $interaction->setLead($this);
        }

        return $this;
    }

    public function removeInteraction(CustomerInteraction $interaction): self
    {
        if ($this->interactions->removeElement($interaction)) {
            if ($interaction->getLead() === $this) {
                $interaction->setLead(null);
            }
        }

        return $this;
    }

    public function __toString(): string
    {
        return $this->getFullName();
    }
}
