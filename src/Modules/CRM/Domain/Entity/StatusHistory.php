<?php

namespace App\Modules\CRM\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Enum\OpportunityStatus;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Table(name: 'crm_status_histories')]
#[ORM\Entity]
#[Serializer\Groups(['summary'])]
class StatusHistory
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: 'string', length: 50, nullable: false, enumType: OpportunityStatus::class, options: ['default' => 'open'])]
    #[Assert\NotNull(message: 'status_history.status.required', groups: ['Create', 'Update'])]
    #[Assert\Choice(choices: ['open', 'won', 'lost'], message: 'status_history.status.invalid', groups: ['Create', 'Update'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected OpportunityStatus $status;

    // L'opportunité n'est pas sérialisée : une fiche d'opportunité expose ses
    // historiques, et chaque historique renvoyant vers elle forme un cycle que
    // le sérialiseur refuse. Le défaut est resté invisible tant qu'aucun
    // historique n'était écrit — l'écouteur qui les crée ne tournait pas.
    // Ignore et non l'absence de groupe : l'attribut Groups posé sur la classe
    // s'applique à toutes ses propriétés, y compris celles qui n'en déclarent
    // aucun. C'est la solution déjà retenue pour Activity::$opportunity.
    #[ORM\ManyToOne(targetEntity: Opportunity::class, fetch: 'EXTRA_LAZY', inversedBy: 'statusHistories')]
    #[ORM\JoinColumn(name: 'opportunity_id', referencedColumnName: 'id', nullable: false)]
    #[Assert\NotNull(message: 'status_history.opportunity.required', groups: ['Create'])]
    #[Serializer\Ignore]
    protected Opportunity $opportunity;

    public function __construct()
    {
        $this->status = OpportunityStatus::OPEN;
    }

    /**
     * Getters and Setters.
     */
    public function getStatus(): OpportunityStatus
    {
        return $this->status;
    }

    public function setStatus(OpportunityStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getOpportunity(): Opportunity
    {
        return $this->opportunity;
    }

    public function setOpportunity(Opportunity $opportunity): self
    {
        $this->opportunity = $opportunity;

        return $this;
    }
}
