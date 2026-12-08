<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Modules\Accounting\Domain\Enum\BankLineStatus;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Mouvement d'un relevé bancaire : montant positif pour un encaissement
 * (crédit en compte), négatif pour un décaissement. Rapproché d'une ou
 * plusieurs lignes d'écriture du compte bancaire dont la somme est égale.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_bank_statement_lines')]
#[ORM\Index(name: 'idx_acc_bank_lines_external', columns: ['external_id'])]
class BankStatementLine
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: BankStatement::class, inversedBy: 'lines')]
    #[ORM\JoinColumn(name: 'statement_id', nullable: false, onDelete: 'CASCADE')]
    protected ?BankStatement $statement = null;

    #[ORM\Column(name: 'line_date', type: Types::DATE_MUTABLE)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $lineDate = null;

    #[ORM\Column(name: 'label', type: Types::STRING, length: 255)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected string $label = '';

    #[ORM\Column(name: 'reference', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $reference = null;

    #[ORM\Column(name: 'partner', type: Types::STRING, length: 150, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected ?string $partner = null;

    #[ORM\Column(name: 'amount', type: 'numeric_float', precision: 18, scale: 2)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotEqualTo(value: 0, message: 'accounting.bank.line.zero')]
    protected float $amount = 0.0;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 20, enumType: BankLineStatus::class)]
    #[Groups(['summary', 'details'])]
    protected BankLineStatus $status = BankLineStatus::UNMATCHED;

    /** Identifiant de la banque (FITID d'un OFX) ou empreinte de la ligne : un relevé réimporté ne double rien. */
    #[ORM\Column(name: 'external_id', type: Types::STRING, length: 100, nullable: true)]
    protected ?string $externalId = null;

    #[ORM\Column(name: 'position', type: Types::INTEGER, options: ['default' => 0])]
    protected int $position = 0;

    #[ORM\Column(name: 'matched_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $matchedAt = null;

    /** @var Collection<int, JournalEntryLine> */
    #[ORM\ManyToMany(targetEntity: JournalEntryLine::class)]
    #[ORM\JoinTable(name: 'acc_bank_line_matches')]
    #[ORM\JoinColumn(name: 'bank_line_id', onDelete: 'CASCADE')]
    #[ORM\InverseJoinColumn(name: 'entry_line_id', onDelete: 'CASCADE')]
    protected Collection $matchedLines;

    public function __construct()
    {
        $this->matchedLines = new ArrayCollection();
    }

    public function getStatement(): ?BankStatement
    {
        return $this->statement;
    }

    public function setStatement(?BankStatement $statement): self
    {
        $this->statement = $statement;

        return $this;
    }

    public function getLineDate(): ?\DateTimeInterface
    {
        return $this->lineDate;
    }

    public function setLineDate(?\DateTimeInterface $lineDate): self
    {
        $this->lineDate = $lineDate;

        return $this;
    }

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): self
    {
        $this->label = mb_substr(trim($label), 0, 255);

        return $this;
    }

    public function getReference(): ?string
    {
        return $this->reference;
    }

    public function setReference(?string $reference): self
    {
        $this->reference = null === $reference || '' === trim($reference) ? null : mb_substr(trim($reference), 0, 100);

        return $this;
    }

    public function getPartner(): ?string
    {
        return $this->partner;
    }

    public function setPartner(?string $partner): self
    {
        $this->partner = null === $partner || '' === trim($partner) ? null : mb_substr(trim($partner), 0, 150);

        return $this;
    }

    public function getAmount(): float
    {
        return $this->amount;
    }

    public function setAmount(float $amount): self
    {
        $this->amount = round($amount, 2);

        return $this;
    }

    public function getStatus(): BankLineStatus
    {
        return $this->status;
    }

    public function setStatus(BankLineStatus $status): self
    {
        $this->status = $status;

        return $this;
    }

    public function getExternalId(): ?string
    {
        return $this->externalId;
    }

    public function setExternalId(?string $externalId): self
    {
        $this->externalId = $externalId;

        return $this;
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

    public function getMatchedAt(): ?\DateTimeInterface
    {
        return $this->matchedAt;
    }

    public function setMatchedAt(?\DateTimeInterface $matchedAt): self
    {
        $this->matchedAt = $matchedAt;

        return $this;
    }

    /** @return Collection<int, JournalEntryLine> */
    public function getMatchedLines(): Collection
    {
        return $this->matchedLines;
    }

    /**
     * Écritures rapprochées, en bref.
     *
     * @return list<array<string, mixed>>
     */
    #[Groups(['summary', 'details'])]
    public function getMatches(): array
    {
        return array_values(array_map(static fn (JournalEntryLine $line) => [
            'id' => $line->getId(),
            'entryId' => $line->getEntry()?->getId(),
            'reference' => $line->getEntry()?->getReference(),
            'date' => $line->getEntry()?->getEntryDate()?->format('Y-m-d'),
            'label' => $line->getLabel() ?: $line->getEntry()?->getLabel(),
            'amount' => round($line->getDebit() - $line->getCredit(), 2),
        ], $this->matchedLines->toArray()));
    }

    #[Groups(['summary', 'details'])]
    public function getStatementId(): ?string
    {
        return $this->statement?->getId();
    }
}
