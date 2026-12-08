<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Modules\Accounting\Domain\Enum\EntryStatus;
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
 * Écriture comptable en partie double. Comptabilisée seulement si elle est équilibrée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_journal_entries')]
#[ORM\UniqueConstraint(name: 'uniq_acc_entry_reference_company', columns: ['reference', 'company_id'])]
#[ORM\Index(name: 'idx_acc_entry_date', columns: ['entry_date'])]
class JournalEntry
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'reference', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected ?string $reference = null;

    #[ORM\ManyToOne(targetEntity: Journal::class)]
    #[ORM\JoinColumn(name: 'journal_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Journal $journal = null;

    #[ORM\Column(name: 'entry_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $entryDate = null;

    #[ORM\Column(name: 'label', type: Types::STRING, length: 255, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected string $label = '';

    #[ORM\Column(name: 'status', type: Types::STRING, length: 30, nullable: false, enumType: EntryStatus::class)]
    #[Groups(['summary', 'details'])]
    protected EntryStatus $status = EntryStatus::DRAFT;

    #[ORM\Column(name: 'source_document', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $sourceDocument = null;

    #[ORM\Column(name: 'total_debit', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $totalDebit = 0.0;

    #[ORM\Column(name: 'total_credit', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected float $totalCredit = 0.0;

    /**
     * Nature d'une écriture de fin d'exercice : `closing` solde les comptes de
     * résultat de l'exercice clos, `opening` reprend les soldes de bilan
     * (à-nouveaux). Null pour toute autre écriture.
     */
    #[ORM\Column(name: 'kind', type: Types::STRING, length: 20, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $kind = null;

    #[ORM\Column(name: 'posted_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $postedAt = null;

    public function __construct()
    {
        $this->lines = new ArrayCollection();
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): self
    {
        $this->reference = $reference;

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

    #[Groups(['summary', 'details'])]
    #[SerializedName('journal')]
    public function getJournalRef(): ?array
    {
        return Ref::of($this->journal, ['name' => 'name']);
    }

    public function getEntryDate(): ?\DateTimeInterface
    {
        return $this->entryDate;
    }

    public function setEntryDate(?\DateTimeInterface $entryDate): self
    {
        $this->entryDate = $entryDate;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): self
    {
        $this->label = $label;

        return $this;
    }

    public function getStatus(): EntryStatus
    {
        return $this->status;
    }

    public function setStatus(EntryStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getSourceDocument(): ?string
    {
        return $this->sourceDocument;
    }

    public function setSourceDocument(?string $sourceDocument): self
    {
        $this->sourceDocument = $sourceDocument;

        return $this;
    }

    public function getTotalDebit(): float
    {
        return $this->totalDebit;
    }

    public function setTotalDebit(float $totalDebit): self
    {
        $this->totalDebit = $totalDebit;

        return $this;
    }

    public function getTotalCredit(): float
    {
        return $this->totalCredit;
    }

    public function setTotalCredit(float $totalCredit): self
    {
        $this->totalCredit = $totalCredit;

        return $this;
    }

    public const KIND_CLOSING = 'closing';
    public const KIND_OPENING = 'opening';

    public function getKind(): ?string
    {
        return $this->kind;
    }

    public function setKind(?string $kind): self
    {
        $this->kind = $kind;

        return $this;
    }

    public function getPostedAt(): ?\DateTimeInterface
    {
        return $this->postedAt;
    }

    public function setPostedAt(?\DateTimeInterface $postedAt): self
    {
        $this->postedAt = $postedAt;

        return $this;
    }

    /** @var Collection<int, JournalEntryLine> */
    #[ORM\OneToMany(targetEntity: JournalEntryLine::class, mappedBy: 'entry', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Groups(['details'])]
    protected Collection $lines;

    /** @return Collection<int, JournalEntryLine> */
    public function getLines(): Collection
    {
        return $this->lines;
    }

    public function addLine(JournalEntryLine $line): self
    {
        $line->setEntry($this)->setPosition($this->lines->count());
        $this->lines->add($line);

        return $this;
    }

    public function recomputeTotals(): void
    {
        $debit = 0.0;
        $credit = 0.0;
        foreach ($this->lines as $line) {
            $debit += $line->getDebit();
            $credit += $line->getCredit();
        }
        $this->totalDebit = round($debit, 2);
        $this->totalCredit = round($credit, 2);
    }

    #[Groups(['summary', 'details'])]
    public function isBalanced(): bool
    {
        return $this->lines->count() >= 2 && abs($this->totalDebit - $this->totalCredit) < 0.005;
    }
}
