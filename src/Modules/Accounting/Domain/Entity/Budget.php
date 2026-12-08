<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Ref;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Budget d'une période : montants prévus par compte général, pour toute la
 * société ou pour un compte analytique (un projet, une agence). Comparé au
 * réalisé (écritures validées) par l'état « Budgets : prévu et réalisé ».
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_budgets')]
class Budget
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 150)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected string $name = '';

    #[ORM\Column(name: 'date_from', type: Types::DATE_MUTABLE)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $dateFrom = null;

    #[ORM\Column(name: 'date_to', type: Types::DATE_MUTABLE)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $dateTo = null;

    #[ORM\ManyToOne(targetEntity: AnalyticAccount::class)]
    #[ORM\JoinColumn(name: 'analytic_account_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?AnalyticAccount $analyticAccount = null;

    #[ORM\Column(name: 'notes', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $notes = null;

    /** @var Collection<int, BudgetLine> */
    #[ORM\OneToMany(targetEntity: BudgetLine::class, mappedBy: 'budget', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    protected Collection $lines;

    public function __construct()
    {
        $this->lines = new ArrayCollection();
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

    public function getDateFrom(): ?\DateTimeInterface
    {
        return $this->dateFrom;
    }

    public function setDateFrom(?\DateTimeInterface $date): self
    {
        $this->dateFrom = $date;

        return $this;
    }

    public function getDateTo(): ?\DateTimeInterface
    {
        return $this->dateTo;
    }

    public function setDateTo(?\DateTimeInterface $date): self
    {
        $this->dateTo = $date;

        return $this;
    }

    public function getAnalyticAccount(): ?AnalyticAccount
    {
        return $this->analyticAccount;
    }

    public function setAnalyticAccount(?AnalyticAccount $account): self
    {
        $this->analyticAccount = $account;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('analyticAccount')]
    public function getAnalyticAccountRef(): ?array
    {
        return Ref::of($this->analyticAccount, ['name' => 'label']);
    }

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = $notes;

        return $this;
    }

    /** @return Collection<int, BudgetLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    /** @return list<BudgetLine> */
    #[Groups(['details'])]
    #[SerializedName('lines')]
    public function getLineList(): array
    {
        return array_values($this->lines->toArray());
    }

    public function addLine(BudgetLine $line): self
    {
        if (!$this->lines->contains($line)) {
            $this->lines->add($line);
            $line->setBudget($this);
        }

        return $this;
    }

    public function removeLine(BudgetLine $line): self
    {
        $this->lines->removeElement($line);

        return $this;
    }

    #[Groups(['summary', 'details'])]
    public function getTotalPlanned(): float
    {
        return round(array_sum(array_map(static fn (BudgetLine $l) => $l->getAmount(), $this->lines->toArray())), 2);
    }

    #[Groups(['summary', 'details'])]
    public function getLabel(): string
    {
        return $this->name;
    }
}
