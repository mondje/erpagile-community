<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Modules\Accounting\Domain\Enum\AccountType;
use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Compte du plan comptable (SYSCOHADA par défaut).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_accounts')]
#[ORM\UniqueConstraint(name: 'uniq_acc_account_code_company', columns: ['code', 'company_id'])]
class Account
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'code', type: Types::STRING, length: 20, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 20, maxMessage: 'resource.field.too_long')]
    protected string $code = '';

    #[ORM\Column(name: 'name', type: Types::STRING, length: 200, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 200, maxMessage: 'resource.field.too_long')]
    protected string $name = '';

    #[ORM\Column(name: 'type', type: Types::STRING, length: 30, nullable: false, enumType: AccountType::class)]
    #[Groups(['summary', 'details'])]
    protected AccountType $type = AccountType::ASSET;

    #[ORM\Column(name: 'reconcilable', type: Types::BOOLEAN, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected bool $reconcilable = false;

    #[ORM\Column(name: 'active', type: Types::BOOLEAN, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected bool $active = true;

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): self
    {
        $this->code = $code;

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

    public function getType(): AccountType
    {
        return $this->type;
    }

    public function setType(AccountType $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function isReconcilable(): bool
    {
        return $this->reconcilable;
    }

    public function setReconcilable(bool $reconcilable): self
    {
        $this->reconcilable = $reconcilable;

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

    #[Groups(['summary', 'details'])]
    public function getLabel(): string
    {
        return $this->code.' — '.$this->name;
    }
}
