<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Compte bancaire (ou de monnaie électronique) de la société : relié à un
 * journal de trésorerie, dont le compte par défaut porte le solde comptable.
 * Ses relevés se rapprochent des écritures de ce compte.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_bank_accounts')]
class BankAccount
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 100)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected string $name = '';

    #[ORM\Column(name: 'bank_name', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $bankName = null;

    /** RIB, IBAN ou numéro de compte Mobile Money. */
    #[ORM\Column(name: 'account_number', type: Types::STRING, length: 60, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 60, maxMessage: 'resource.field.too_long')]
    protected ?string $accountNumber = null;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3)]
    #[Groups(['summary', 'details'])]
    protected string $currency = 'XOF';

    #[ORM\ManyToOne(targetEntity: Journal::class)]
    #[ORM\JoinColumn(name: 'journal_id', nullable: false, onDelete: 'RESTRICT')]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Journal $journal = null;

    #[ORM\Column(name: 'active', type: Types::BOOLEAN, options: ['default' => true])]
    #[Groups(['summary', 'details'])]
    protected bool $active = true;

    #[ORM\Column(name: 'notes', type: Types::TEXT, nullable: true)]
    #[Groups(['details'])]
    protected ?string $notes = null;

    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = trim($name);

        return $this;
    }

    public function getBankName(): ?string
    {
        return $this->bankName;
    }

    public function setBankName(?string $bankName): self
    {
        $this->bankName = $bankName;

        return $this;
    }

    public function getAccountNumber(): ?string
    {
        return $this->accountNumber;
    }

    public function setAccountNumber(?string $accountNumber): self
    {
        $this->accountNumber = $accountNumber;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = strtoupper(trim($currency));

        return $this;
    }

    public function getJournal(): ?Journal
    {
        return $this->journal;
    }

    public function setJournal(?Journal $journal): self
    {
        $this->journal = $journal;

        return $this;
    }

    /** Compte général où se lisent les mouvements de ce compte bancaire. */
    public function getLedgerAccount(): ?Account
    {
        return $this->journal?->getDefaultAccount();
    }

    #[Groups(['summary', 'details'])]
    public function getLedgerAccountLabel(): ?string
    {
        $account = $this->getLedgerAccount();

        return null === $account ? null : $account->getCode().' — '.$account->getName();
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

    public function getNotes(): ?string
    {
        return $this->notes;
    }

    public function setNotes(?string $notes): self
    {
        $this->notes = $notes;

        return $this;
    }

    /** Libellé des listes de choix (relevés). */
    #[Groups(['summary', 'details'])]
    public function getLabel(): string
    {
        return null !== $this->bankName && '' !== $this->bankName ? $this->name.' ('.$this->bankName.')' : $this->name;
    }
}
