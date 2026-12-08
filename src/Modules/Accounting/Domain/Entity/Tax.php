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
 * Taxe applicable aux lignes de facture (TVA…), avec son compte de contrepartie.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_taxes')]
#[ORM\UniqueConstraint(name: 'uniq_acc_tax_name_company', columns: ['name', 'company_id'])]
class Tax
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

    #[ORM\Column(name: 'rate', type: 'numeric_float', precision: 5, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, max: 100, notInRangeMessage: 'resource.field.between')]
    protected float $rate = 0.0;

    #[ORM\Column(name: 'scope', type: Types::STRING, length: 20, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 20, maxMessage: 'resource.field.too_long')]
    #[Assert\Choice(callback: [\App\Modules\Accounting\Domain\Enum\TaxScope::class, 'values'], message: 'resource.enum.invalid')]
    protected string $scope = 'sale';

    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Account $account = null;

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

    public function getRate(): float
    {
        return $this->rate;
    }

    public function setRate(float $rate): self
    {
        $this->rate = $rate;

        return $this;
    }

    public function getScope(): string
    {
        return $this->scope;
    }

    public function setScope(string $scope): self
    {
        $this->scope = $scope;

        return $this;
    }

    public function getAccount(): ?Account
    {
        return $this->account;
    }

    public function setAccount(?Account $account): self
    {
        $this->account = $account;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('account')]
    public function getAccountRef(): ?array
    {
        return Ref::of($this->account, ['name' => 'label']);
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
