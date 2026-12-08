<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Nature d'absence : congés payés, maladie, sans solde…
 * Le décompte des congés payés s'appuie sur `deductsFromBalance`.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'hr_leave_types')]
#[ORM\UniqueConstraint(name: 'uniq_hr_leave_type_code_company', columns: ['code', 'company_id'])]
class LeaveType
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 100, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected string $name = '';

    #[ORM\Column(name: 'code', type: Types::STRING, length: 30, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected string $code = '';

    #[ORM\Column(name: 'color', type: Types::STRING, length: 20, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 20, maxMessage: 'resource.field.too_long')]
    protected ?string $color = null;

    #[ORM\Column(name: 'paid', type: Types::BOOLEAN, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected bool $paid = true;

    #[ORM\Column(name: 'deducts_from_balance', type: Types::BOOLEAN, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected bool $deductsFromBalance = true;

    #[ORM\Column(name: 'requires_approval', type: Types::BOOLEAN, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected bool $requiresApproval = true;

    #[ORM\Column(name: 'max_days_per_request', type: 'numeric_float', precision: 5, scale: 1, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $maxDaysPerRequest = null;

    #[ORM\Column(name: 'active', type: Types::BOOLEAN, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected bool $active = true;

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): self
    {
        $this->code = $code;

        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): self
    {
        $this->color = $color;

        return $this;
    }

    public function isPaid(): bool
    {
        return $this->paid;
    }

    public function setPaid(bool $paid): self
    {
        $this->paid = $paid;

        return $this;
    }

    public function isDeductsFromBalance(): bool
    {
        return $this->deductsFromBalance;
    }

    public function setDeductsFromBalance(bool $deductsFromBalance): self
    {
        $this->deductsFromBalance = $deductsFromBalance;

        return $this;
    }

    public function isRequiresApproval(): bool
    {
        return $this->requiresApproval;
    }

    public function setRequiresApproval(bool $requiresApproval): self
    {
        $this->requiresApproval = $requiresApproval;

        return $this;
    }

    public function getMaxDaysPerRequest(): ?float
    {
        return $this->maxDaysPerRequest;
    }

    public function setMaxDaysPerRequest(?float $maxDaysPerRequest): self
    {
        $this->maxDaysPerRequest = $maxDaysPerRequest;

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
}
