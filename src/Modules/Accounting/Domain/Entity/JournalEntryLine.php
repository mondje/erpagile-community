<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Ref;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Serializer\Attribute\SerializedName;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Ligne d'écriture : un compte, un montant au débit ou au crédit.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_journal_entry_lines')]
#[ORM\Index(name: 'idx_acc_line_reconcile', columns: ['reconcile_code'])]
class JournalEntryLine
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: JournalEntry::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(name: 'entry_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    protected ?JournalEntry $entry = null;

    #[ORM\ManyToOne(targetEntity: Account::class)]
    #[ORM\JoinColumn(name: 'account_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Account $account = null;

    /** Compte analytique (projet, agence…) : ventile le produit ou la charge de la ligne. */
    #[ORM\ManyToOne(targetEntity: AnalyticAccount::class)]
    #[ORM\JoinColumn(name: 'analytic_account_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?AnalyticAccount $analyticAccount = null;

    #[ORM\Column(name: 'label', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected ?string $label = null;

    #[ORM\Column(name: 'partner', type: Types::STRING, length: 200, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 200, maxMessage: 'resource.field.too_long')]
    protected ?string $partner = null;

    #[ORM\Column(name: 'debit', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected float $debit = 0.0;

    #[ORM\Column(name: 'credit', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected float $credit = 0.0;

    /** Code de lettrage commun aux lignes qui se soldent (facture et ses règlements). */
    #[ORM\Column(name: 'reconcile_code', type: Types::STRING, length: 20, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $reconcileCode = null;

    #[ORM\Column(name: 'reconciled_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['details'])]
    protected ?\DateTimeInterface $reconciledAt = null;

    #[ORM\Column(name: 'position', type: Types::INTEGER, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected int $position = 0;

    public function getEntry(): ?JournalEntry
    {
        return $this->entry;
    }

    public function setEntry(?JournalEntry $entry): self
    {
        $this->entry = $entry;

        return $this;
    }

    #[Groups(['none'])]
    #[SerializedName('entry')]
    public function getEntryRef(): ?array
    {
        return Ref::of($this->entry, ['reference' => 'reference']);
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
        return Ref::of($this->account, ['name' => 'label', 'code' => 'code']);
    }

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function getPartner(): ?string
    {
        return $this->partner;
    }

    public function setPartner(?string $partner): self
    {
        $this->partner = $partner;

        return $this;
    }

    public function getDebit(): float
    {
        return $this->debit;
    }

    public function setDebit(float $debit): self
    {
        $this->debit = $debit;

        return $this;
    }

    public function getCredit(): float
    {
        return $this->credit;
    }

    public function setCredit(float $credit): self
    {
        $this->credit = $credit;

        return $this;
    }

    public function getReconcileCode(): ?string
    {
        return $this->reconcileCode;
    }

    public function setReconcileCode(?string $code): self
    {
        $this->reconcileCode = $code;
        $this->reconciledAt = null === $code ? null : new \DateTime();

        return $this;
    }

    public function getReconciledAt(): ?\DateTimeInterface
    {
        return $this->reconciledAt;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;

        return $this;
    }

    #[Assert\Callback]
    public function validateAmounts(ExecutionContextInterface $context): void
    {
        if (($this->debit > 0) === ($this->credit > 0)) {
            $context->buildViolation('accounting.entry.debit_or_credit')->atPath('debit')->addViolation();
        }
    }

    public function getAnalyticAccount(): ?AnalyticAccount
    {
        return $this->analyticAccount;
    }

    public function setAnalyticAccount(?AnalyticAccount $analyticAccount): self
    {
        $this->analyticAccount = $analyticAccount;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('analyticAccount')]
    public function getAnalyticAccountRef(): ?array
    {
        return Ref::of($this->analyticAccount, ['name' => 'label']);
    }
}
