<?php

namespace App\Modules\CRM\Domain\Entity;

use App\Doctrine\Type\NumericFloatType;
use App\Entity\User;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Enum\OpportunityStage;
use App\Shared\Enum\OpportunityStatus;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Table(name: 'crm_opportunities')]
#[ORM\UniqueConstraint(name: 'uniq_crm_opportunities_title_company', columns: ['title', 'company_id'])]
#[ORM\Entity]
// Titre unique dans une société : deux sociétés peuvent suivre la même affaire.
#[UniqueEntity(fields: ['title', 'company'], message: 'opportunity.title.already_used', errorPath: 'title', groups: ['Create', 'Update'])]
class Opportunity
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotNull(message: 'opportunity.title.required', groups: ['Create', 'Update'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected string $title;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $description = null;

    #[ORM\Column(type: NumericFloatType::NAME, precision: 10, scale: 2, nullable: true, options: ['default' => 0])]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?float $estimatedValue = null;

    #[ORM\Column(type: Types::SMALLINT, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, max: 100, groups: ['Create', 'Update'])]
    protected ?int $probability = null;

    /** Devise du montant estimé (ISO 4217) ; celle de la société par défaut. */
    #[ORM\Column(length: 3, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Currency(message: 'resource.field.invalid', groups: ['Create', 'Update'])]
    protected ?string $currency = null;

    /** Date de signature attendue : sert au prévisionnel et au calendrier. */
    #[ORM\Column(name: 'expected_closing_date', type: Types::DATE_IMMUTABLE, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?\DateTimeImmutable $expectedClosingDate = null;

    #[ORM\OneToMany(targetEntity: Activity::class, mappedBy: 'opportunity', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Serializer\SerializedName('activities')]
    protected Collection $activities;

    #[ORM\OneToMany(targetEntity: StatusHistory::class, mappedBy: 'opportunity', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['createdAt' => 'DESC'])]
    #[Serializer\Groups(['details'])]
    protected Collection $statusHistories;

    #[ORM\OneToMany(targetEntity: CustomerInteraction::class, mappedBy: 'opportunity', cascade: ['persist', 'remove'], orphanRemoval: true)]
    protected Collection $interactions;

    #[ORM\Column(type: 'string', length: 50, nullable: false, enumType: OpportunityStatus::class, options: ['default' => 'open'])]
    #[Assert\NotNull(message: 'opportunity.status.required', groups: ['Create', 'Update'])]
    #[Assert\Choice(choices: [OpportunityStatus::OPEN, OpportunityStatus::WON, OpportunityStatus::LOST], message: 'opportunity.status.invalid', groups: ['Create', 'Update'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected OpportunityStatus $status;

    #[ORM\Column(type: 'string', length: 50, nullable: false, enumType: OpportunityStage::class, options: ['default' => 'prospecting'])]
    #[Assert\NotNull(message: 'opportunity.status.required', groups: ['Create', 'Update'])]
    #[Assert\Choice(choices: [OpportunityStage::PROSPECTING, OpportunityStage::QUALIFICATION, OpportunityStage::PROPOSAL, OpportunityStage::NEGOTIATION, OpportunityStage::WON, OpportunityStage::LOST], message: 'opportunity.stage.invalid', groups: ['Create', 'Update'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected OpportunityStage $stage;

    #[ORM\ManyToOne(targetEntity: Contact::class, fetch: 'EXTRA_LAZY')]
    #[ORM\JoinColumn(name: 'contact_id', referencedColumnName: 'id', nullable: false)]
    #[Assert\NotNull(message: 'opportunity.contact.required', groups: ['Create'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected Contact $contact;

    #[ORM\ManyToOne(targetEntity: Customer::class, fetch: 'EXTRA_LAZY')]
    #[ORM\JoinColumn(name: 'customer_id', referencedColumnName: 'id', nullable: false)]
    #[Assert\NotNull(message: 'opportunity.customer.required', groups: ['Create'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected Customer $customer;

    #[ORM\ManyToOne(targetEntity: User::class, fetch: 'EXTRA_LAZY')]
    #[ORM\JoinColumn(name: 'assigned_to_id', referencedColumnName: 'id', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?User $assignedTo = null;

    #[ORM\Column(name: 'closed_at', type: 'datetime', length: 50, unique: false, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?\DateTime $closedAt = null;

    public function __construct()
    {
        $this->estimatedValue = 0.0;
        $this->probability = 0;
        $this->activities = new ArrayCollection();
        $this->statusHistories = new ArrayCollection();
        $this->interactions = new ArrayCollection();
        $this->status = OpportunityStatus::OPEN;
        $this->stage = OpportunityStage::PROSPECTING;
    }

    /**
     * Getters and Setters.
     */
    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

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

    public function getEstimatedValue(): ?float
    {
        return $this->estimatedValue;
    }

    public function setEstimatedValue(?float $estimatedValue): self
    {
        $this->estimatedValue = $estimatedValue;

        return $this;
    }

    public function getProbability(): ?int
    {
        return $this->probability;
    }

    public function setProbability(?int $probability): self
    {
        $this->probability = $probability;

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(?string $currency): self
    {
        $this->currency = null === $currency || '' === $currency ? null : strtoupper($currency);

        return $this;
    }

    public function getExpectedClosingDate(): ?\DateTimeImmutable
    {
        return $this->expectedClosingDate;
    }

    public function setExpectedClosingDate(?\DateTimeImmutable $expectedClosingDate): self
    {
        $this->expectedClosingDate = $expectedClosingDate;

        return $this;
    }

    public function getActivities(): Collection
    {
        return $this->activities;
    }

    public function addActivity(Activity $activity): self
    {
        if (!$this->activities->contains($activity)) {
            $this->activities[] = $activity;
            $activity->setOpportunity($this);
        }

        return $this;
    }

    public function removeActivity(Activity $activity): self
    {
        if ($this->activities->removeElement($activity)) {
            // set the owning side to null (unless already changed)
            if ($activity->getOpportunity() === $this) {
                $activity->setOpportunity(null); // Important pour orphanRemoval=true
            }
        }

        return $this;
    }

    public function getStatusHistories(): Collection
    {
        return $this->statusHistories;
    }

    public function addStatusHistory(StatusHistory $statusHistory): self
    {
        if (!$this->statusHistories->contains($statusHistory)) {
            $this->statusHistories[] = $statusHistory;
            $statusHistory->setOpportunity($this);
        }

        return $this;
    }

    public function removeStatusHistory(StatusHistory $statusHistory): self
    {
        if ($this->statusHistories->removeElement($statusHistory)) {
            // set the owning side to null (unless already changed)
            if ($statusHistory->getOpportunity() === $this) {
                $statusHistory->setOpportunity($this);
            }
        }

        return $this;
    }

    public function getStatus(): OpportunityStatus
    {
        return $this->status;
    }

    public function setStatus(OpportunityStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getStage(): OpportunityStage
    {
        return $this->stage;
    }

    public function setStage(OpportunityStage $stage): self
    {
        $this->stage = $stage;

        return $this;
    }

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    public function setCustomer(Customer $customer): self
    {
        $this->customer = $customer;

        return $this;
    }

    public function getAssignedTo(): ?User
    {
        return $this->assignedTo;
    }

    public function setAssignedTo(?User $assignedTo): self
    {
        $this->assignedTo = $assignedTo;

        return $this;
    }

    public function getContact(): Contact
    {
        return $this->contact;
    }

    public function setContact(Contact $contact): self
    {
        $this->contact = $contact;

        return $this;
    }

    public function getClosedAt(): ?\DateTime
    {
        return $this->closedAt;
    }

    public function setClosedAt(?\DateTime $closedAt): self
    {
        $this->closedAt = $closedAt;

        return $this;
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
            $interaction->setOpportunity($this);
        }

        return $this;
    }

    public function removeInteraction(CustomerInteraction $interaction): self
    {
        if ($this->interactions->removeElement($interaction)) {
            if ($interaction->getOpportunity() === $this) {
                $interaction->setOpportunity(null);
            }
        }

        return $this;
    }
}
