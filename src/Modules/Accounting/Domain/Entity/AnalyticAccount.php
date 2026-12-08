<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Ref;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Compte analytique (un projet, une agence, un chantier…) d'un axe : posé
 * sur les lignes de facture et d'écriture, il ventile produits et charges.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_analytic_accounts')]
#[ORM\UniqueConstraint(name: 'uniq_acc_analytic_code', columns: ['company_id', 'code'])]
class AnalyticAccount
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: AnalyticPlan::class)]
    #[ORM\JoinColumn(name: 'plan_id', referencedColumnName: 'id', nullable: false, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?AnalyticPlan $plan = null;

    #[ORM\Column(name: 'code', type: Types::STRING, length: 30)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected string $code = '';

    #[ORM\Column(name: 'name', type: Types::STRING, length: 150)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected string $name = '';

    #[ORM\Column(name: 'active', type: Types::BOOLEAN)]
    #[Groups(['summary', 'details'])]
    protected bool $active = true;

    public function getPlan(): ?AnalyticPlan
    {
        return $this->plan;
    }

    public function setPlan(?AnalyticPlan $plan): self
    {
        $this->plan = $plan;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('plan')]
    public function getPlanRef(): ?array
    {
        return Ref::of($this->plan);
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): self
    {
        $this->code = mb_strtoupper(trim($code));

        return $this;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function isActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): self
    {
        $this->active = $active;

        return $this;
    }

    /** « CODE · Nom », pour les listes de choix. */
    #[Groups(['summary', 'details'])]
    public function getLabel(): string
    {
        return $this->code.' · '.$this->name;
    }
}
