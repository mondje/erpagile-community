<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Modules\Accounting\Domain\Enum\JournalType;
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
 * Journal comptable : ventes, achats, banque, caisse, opérations diverses.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_journals')]
#[ORM\UniqueConstraint(name: 'uniq_acc_journal_code_company', columns: ['code', 'company_id'])]
class Journal
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'code', type: Types::STRING, length: 10, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 10, maxMessage: 'resource.field.too_long')]
    protected string $code = '';

    #[ORM\Column(name: 'name', type: Types::STRING, length: 150, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected string $name = '';

    #[ORM\Column(name: 'type', type: Types::STRING, length: 30, nullable: false, enumType: JournalType::class)]
    #[Groups(['summary', 'details'])]
    protected JournalType $type = JournalType::GENERAL;

    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'default_account_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?Account $defaultAccount = null;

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

    public function getType(): JournalType
    {
        return $this->type;
    }

    public function setType(JournalType $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getDefaultAccount(): ?Account
    {
        return $this->defaultAccount;
    }

    public function setDefaultAccount(?Account $defaultAccount): self
    {
        $this->defaultAccount = $defaultAccount;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('defaultAccount')]
    public function getDefaultAccountRef(): ?array
    {
        return Ref::of($this->defaultAccount, ['name' => 'label']);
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
