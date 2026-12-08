<?php

namespace App\Modules\CRM\Domain\Entity;

use App\Entity\Company;
use App\Entity\User;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Enum\InteractionType;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Customer interaction entity to track communications and activities with customers.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_customer_interactions')]
class CustomerInteraction
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    // use BelongsToCompany; // Removed for explicit definition

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(name: 'company_id', referencedColumnName: 'id', nullable: true)]
    #[Serializer\Groups(['details'])]
    protected ?Company $company = null;

    #[ORM\Column(name: 'type', type: 'string', length: 20, nullable: false, enumType: InteractionType::class)]
    #[Assert\NotNull(message: 'customer_interaction.type.required', groups: ['Default'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected InteractionType $type;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotNull(message: 'customer_interaction.title.required', groups: ['Default'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected string $title;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $description = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?\DateTimeImmutable $interactionDate = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $duration = null; // e.g., "30 min", "1 hour", "2 hours"

    #[ORM\ManyToOne(targetEntity: Customer::class, inversedBy: 'interactions')]
    #[ORM\JoinColumn(name: 'customer_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'customer_interaction.customer.required', groups: ['Create'])]
    protected Customer $customer;

    #[ORM\ManyToOne(targetEntity: Contact::class, inversedBy: 'interactions')]
    #[ORM\JoinColumn(name: 'contact_id', referencedColumnName: 'id', nullable: true)]
    protected ?Contact $contact = null;

    // Pas de groupe de sérialisation ici, comme pour $customer et $contact :
    // Opportunity sérialise ses interactions, et exposer le retour vers
    // l'opportunité referme le cycle (CircularReferenceException sur /api/crm/opportunities).
    #[ORM\ManyToOne(targetEntity: Opportunity::class, inversedBy: 'interactions')]
    #[ORM\JoinColumn(name: 'opportunity_id', referencedColumnName: 'id', nullable: true)]
    protected ?Opportunity $opportunity = null;

    #[ORM\ManyToOne(targetEntity: Lead::class, inversedBy: 'interactions')]
    #[ORM\JoinColumn(name: 'lead_id', referencedColumnName: 'id', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?Lead $lead = null;

    #[ORM\ManyToOne(targetEntity: User::class, fetch: 'EXTRA_LAZY')]
    #[ORM\JoinColumn(name: 'assigned_to_id', referencedColumnName: 'id', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?User $assignedTo = null;

    #[ORM\Column(type: Types::STRING, length: 50, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $outcome = null; // e.g., "Successful", "No Answer", "Left Voicemail", "Follow Up Needed"

    public function __construct()
    {
        $this->interactionDate = new \DateTimeImmutable();
    }

    // Getters and Setters
    public function getType(): InteractionType
    {
        return $this->type;
    }

    public function setType(InteractionType $type): self
    {
        $this->type = $type;

        return $this;
    }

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

    public function getInteractionDate(): ?\DateTimeImmutable
    {
        return $this->interactionDate;
    }

    public function setInteractionDate(?\DateTimeImmutable $interactionDate): self
    {
        $this->interactionDate = $interactionDate;

        return $this;
    }

    public function getDuration(): ?string
    {
        return $this->duration;
    }

    public function setDuration(?string $duration): self
    {
        $this->duration = $duration;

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

    public function getContact(): ?Contact
    {
        return $this->contact;
    }

    public function setContact(?Contact $contact): self
    {
        $this->contact = $contact;

        return $this;
    }

    public function getOpportunity(): ?Opportunity
    {
        return $this->opportunity;
    }

    public function setOpportunity(?Opportunity $opportunity): self
    {
        $this->opportunity = $opportunity;

        return $this;
    }

    public function getLead(): ?Lead
    {
        return $this->lead;
    }

    public function setLead(?Lead $lead): self
    {
        $this->lead = $lead;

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

    public function getOutcome(): ?string
    {
        return $this->outcome;
    }

    public function setOutcome(?string $outcome): self
    {
        $this->outcome = $outcome;

        return $this;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function setCompany(Company $company): self
    {
        $this->company = $company;

        return $this;
    }

    /**
     * Rattachements exposés en scalaires, non en objets.
     *
     * Customer, Contact et Opportunity sérialisent tous leurs interactions :
     * renvoyer l'objet parent referme le cycle et fait échouer la sérialisation
     * (voir les commentaires sur $customer et $opportunity). Une chaîne ne peut
     * pas boucler, et c'est tout ce dont une liste d'interactions a besoin — sans
     * ces champs, elle n'indiquerait pas de qui elle parle.
     */
    #[Serializer\Groups(['summary', 'details'])]
    public function getCustomerName(): ?string
    {
        return $this->customer?->getName();
    }

    #[Serializer\Groups(['summary', 'details'])]
    public function getCustomerId(): ?string
    {
        return $this->customer?->getId();
    }

    #[Serializer\Groups(['summary', 'details'])]
    public function getContactName(): ?string
    {
        return $this->contact?->getFullName();
    }

    #[Serializer\Groups(['summary', 'details'])]
    public function getContactId(): ?string
    {
        return $this->contact?->getId();
    }

    #[Serializer\Groups(['summary', 'details'])]
    public function getOpportunityTitle(): ?string
    {
        return $this->opportunity?->getTitle();
    }
}
