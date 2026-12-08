<?php

namespace App\Modules\CRM\Domain\Entity;

use App\Entity\User;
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
#[ORM\Table(name: 'crm_activities')]
#[ORM\Entity]
#[Serializer\Groups(['summary', 'details'])]
class Activity
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: ActivityType::class)]
    #[ORM\JoinColumn(name: 'activity_type_id', referencedColumnName: 'id', nullable: false)]
    #[Assert\NotNull(message: 'activity.type.required', groups: ['Default'])]
    #[Serializer\Groups(['summary', 'details'])]
    #[Serializer\SerializedName('activity_type')]
    protected ActivityType $activityType;

    #[ORM\Column(type: 'string', length: 255)]
    #[Assert\NotNull(message: 'activity.title.required', groups: ['Default'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected string $title;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $description = null;

    #[ORM\ManyToOne(targetEntity: Opportunity::class, fetch: 'EXTRA_LAZY', inversedBy: 'activities')]
    #[ORM\JoinColumn(name: 'opportunity_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'activity.opportunity.required', groups: ['Create'])]
    #[Serializer\Ignore]
    protected Opportunity $opportunity;

    #[ORM\ManyToOne(targetEntity: 'App\Entity\User', fetch: 'EXTRA_LAZY')]
    #[ORM\JoinColumn(name: 'assigned_to_id', referencedColumnName: 'id', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?User $assignedTo = null;

    // Activity due date field
    #[ORM\Column(name: 'due_date', type: 'datetime', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?\DateTime $dueDate = null;

    #[ORM\Column(name: 'completed', type: 'boolean', options: ['default' => false])]
    #[Serializer\Groups(['summary', 'details'])]
    protected bool $done;

    public function __construct()
    {
        $this->done = false; // Default value for done
    }

    /**
     * Getters and Setters.
     */
    public function getActivityType(): ActivityType
    {
        return $this->activityType;
    }

    public function setActivityType(ActivityType $activityType): self
    {
        $this->activityType = $activityType;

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

    public function getOpportunity(): ?Opportunity
    {
        return $this->opportunity;
    }

    public function setOpportunity(?Opportunity $opportunity): self
    {
        $this->opportunity = $opportunity;

        return $this;
    }

    public function getDueDate(): ?\DateTime
    {
        return $this->dueDate;
    }

    public function setDueDate(?\DateTime $dueDate): self
    {
        $this->dueDate = $dueDate;

        return $this;
    }

    public function isDone(): bool
    {
        return $this->done;
    }

    public function setDone(bool $done): self
    {
        $this->done = $done;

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

    /**
     * Opportunité et type exposés en scalaires.
     *
     * $opportunity porte Serializer\Ignore : Opportunity sérialise ses activités,
     * donc renvoyer l'objet refermerait le cycle. Une liste d'activités doit
     * pourtant dire à quelle affaire chacune se rattache — sans quoi elle n'est
     * qu'une suite de titres.
     */
    #[Serializer\Groups(['summary', 'details'])]
    public function getOpportunityTitle(): ?string
    {
        return $this->opportunity->getTitle();
    }

    #[Serializer\Groups(['summary', 'details'])]
    public function getOpportunityId(): ?string
    {
        return $this->opportunity->getId();
    }

    #[Serializer\Groups(['summary', 'details'])]
    public function getActivityTypeName(): ?string
    {
        return $this->activityType->getName();
    }

    #[Serializer\Groups(['summary', 'details'])]
    public function getActivityTypeId(): ?string
    {
        return $this->activityType->getId();
    }

    #[Serializer\Groups(['summary', 'details'])]
    public function getAssignedToName(): ?string
    {
        // User n'expose pas de nom complet : on le compose ici plutôt que de
        // faire porter aux descripteurs deux colonnes pour une seule personne.
        return null === $this->assignedTo
            ? null
            : trim($this->assignedTo->getFirstName().' '.$this->assignedTo->getLastName());
    }
}
