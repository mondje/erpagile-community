<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Entity;

use App\Modules\Accounting\Domain\Enum\PaymentMethod;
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
 * Règlement d'une facture (encaissement client ou décaissement fournisseur).
 * L'enregistrement met à jour le montant payé de la facture et génère l'écriture de trésorerie.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_payments')]
class Payment
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: Invoice::class)]
    #[ORM\JoinColumn(name: 'invoice_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Invoice $invoice = null;

    #[ORM\ManyToOne(targetEntity: Journal::class)]
    #[ORM\JoinColumn(name: 'journal_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Journal $journal = null;

    #[ORM\Column(name: 'payment_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $paymentDate = null;

    #[ORM\Column(name: 'amount', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0.01, minMessage: 'resource.field.min')]
    protected float $amount = 0.0;

    /** Montant encaissé ou décaissé dans la devise de la société, au cours du jour du règlement. */
    #[ORM\Column(name: 'company_amount', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['details'])]
    protected ?float $companyAmount = null;

    #[ORM\Column(name: 'method', type: Types::STRING, length: 30, nullable: false, enumType: PaymentMethod::class)]
    #[Groups(['summary', 'details'])]
    protected PaymentMethod $method = PaymentMethod::BANK_TRANSFER;

    #[ORM\Column(name: 'reference', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $reference = null;

    #[ORM\ManyToOne(targetEntity: JournalEntry::class)]
    #[ORM\JoinColumn(name: 'entry_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?JournalEntry $entry = null;

    public function getInvoice(): ?Invoice
    {
        return $this->invoice;
    }

    public function setInvoice(?Invoice $invoice): self
    {
        $this->invoice = $invoice;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('invoice')]
    public function getInvoiceRef(): ?array
    {
        return Ref::of($this->invoice, ['name' => 'number', 'partner' => 'partnerName']);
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

    public function getPaymentDate(): ?\DateTimeInterface
    {
        return $this->paymentDate;
    }

    public function setPaymentDate(?\DateTimeInterface $paymentDate): self
    {
        $this->paymentDate = $paymentDate;

        return $this;
    }

    public function getAmount(): float
    {
        return $this->amount;
    }

    public function setAmount(float $amount): self
    {
        $this->amount = $amount;

        return $this;
    }

    public function getCompanyAmount(): ?float
    {
        return $this->companyAmount;
    }

    public function setCompanyAmount(?float $companyAmount): self
    {
        $this->companyAmount = $companyAmount;

        return $this;
    }

    public function getMethod(): PaymentMethod
    {
        return $this->method;
    }

    public function setMethod(PaymentMethod $method): self
    {
        $this->method = $method;

        return $this;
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

    public function getEntry(): ?JournalEntry
    {
        return $this->entry;
    }

    public function setEntry(?JournalEntry $entry): self
    {
        $this->entry = $entry;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('entry')]
    public function getEntryRef(): ?array
    {
        return Ref::of($this->entry, ['name' => 'reference']);
    }
}
