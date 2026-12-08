<?php

declare(strict_types=1);

namespace App\Modules\Pos\Domain\Entity;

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
 * Encaissement en caisse (ou remboursement) : montant, mode, monnaie rendue,
 * pièce d'origine (commande du restaurant, billet…) et part de TVA, pour
 * l'écriture des ventes du jour.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'pos_payments')]
#[ORM\UniqueConstraint(name: 'uniq_pos_payment_number_company', columns: ['number', 'company_id'])]
#[ORM\Index(name: 'idx_pos_payment_source', columns: ['source', 'source_id'])]
class PosPayment
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: CashSession::class, inversedBy: 'payments')]
    #[ORM\JoinColumn(name: 'session_id', referencedColumnName: 'id', nullable: true, onDelete: 'RESTRICT')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?CashSession $session = null;

    #[ORM\Column(name: 'number', type: Types::STRING, length: 30, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long_max')]
    protected string $number = '';

    #[ORM\Column(name: 'paid_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $paidAt = null;

    #[ORM\Column(name: 'kind', type: Types::STRING, length: 30, nullable: false, enumType: \App\Modules\Pos\Domain\Enum\PaymentKind::class)]
    #[Groups(['summary', 'details'])]
    protected \App\Modules\Pos\Domain\Enum\PaymentKind $kind = \App\Modules\Pos\Domain\Enum\PaymentKind::SALE;

    #[ORM\Column(name: 'method', type: Types::STRING, length: 30, nullable: false, enumType: \App\Modules\Pos\Domain\Enum\PaymentMethod::class)]
    #[Groups(['summary', 'details'])]
    protected \App\Modules\Pos\Domain\Enum\PaymentMethod $method = \App\Modules\Pos\Domain\Enum\PaymentMethod::CASH;

    #[ORM\Column(name: 'amount', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0.01, minMessage: 'resource.field.min')]
    protected float $amount = 0.0;

    #[ORM\Column(name: 'tendered', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected ?float $tendered = null;

    #[ORM\Column(name: 'change_given', type: 'numeric_float', precision: 15, scale: 2, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?float $changeGiven = null;

    #[ORM\Column(name: 'tax_amount', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected float $taxAmount = 0.0;

    #[ORM\Column(name: 'label', type: Types::STRING, length: 255, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long_max')]
    protected string $label = '';

    #[ORM\Column(name: 'source', type: Types::STRING, length: 30, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long_max')]
    protected string $source = 'pos';

    #[ORM\Column(name: 'source_id', type: Types::STRING, length: 36, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 36, maxMessage: 'resource.field.too_long_max')]
    protected ?string $sourceId = null;

    #[ORM\Column(name: 'source_number', type: Types::STRING, length: 50, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 50, maxMessage: 'resource.field.too_long_max')]
    protected ?string $sourceNumber = null;

    #[ORM\Column(name: 'income_role', type: Types::STRING, length: 40, nullable: false)]
    #[Assert\Length(max: 40, maxMessage: 'resource.field.too_long_max')]
    protected string $incomeRole = 'income';

    #[ORM\Column(name: 'reference', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long_max')]
    protected ?string $reference = null;

    #[ORM\ManyToOne(targetEntity: PosPayment::class)]
    #[ORM\JoinColumn(name: 'refund_of_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?PosPayment $refundOf = null;

    public function isRefund(): bool
    {
        return \App\Modules\Pos\Domain\Enum\PaymentKind::REFUND === $this->kind;
    }

    /** Montant compté dans la caisse : négatif pour un remboursement. */
    #[Groups(['summary', 'details'])]
    public function getSignedAmount(): float
    {
        return $this->isRefund() ? -$this->amount : $this->amount;
    }

    #[Groups(['summary', 'details'])]
    public function getCashierName(): ?string
    {
        return self::personName($this->createdBy);
    }

    /** Photo de profil de cette personne (initiales à l'écran sinon). */
    #[Groups(['summary', 'details'])]
    public function getCashierPhoto(): ?string
    {
        return $this->createdBy?->getPhoto();
    }

    #[Groups(['summary', 'details'])]
    public function getRegisterName(): ?string
    {
        return $this->session?->getRegister()?->getName();
    }

    #[Groups(['summary', 'details'])]
    public function getCurrency(): ?string
    {
        return $this->session?->getCurrency();
    }

    /** Nom affiché d'un utilisateur : prénom et nom, sinon identifiant. */
    private static function personName(?\App\Entity\User $user): ?string
    {
        if (null === $user) {
            return null;
        }
        $name = trim($user->getFirstName().' '.$user->getLastName());

        return '' !== $name ? $name : $user->getUsername();
    }

    public function getSession(): ?CashSession
    {
        return $this->session;
    }

    public function setSession(?CashSession $session): self
    {
        $this->session = $session;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('session')]
    public function getSessionRef(): ?array
    {
        return Ref::of($this->session, ['number' => 'number']);
    }

    public function getNumber(): string
    {
        return $this->number;
    }

    public function setNumber(string $number): self
    {
        $this->number = $number;

        return $this;
    }

    public function getPaidAt(): ?\DateTimeInterface
    {
        return $this->paidAt;
    }

    public function setPaidAt(?\DateTimeInterface $paidAt): self
    {
        $this->paidAt = $paidAt;

        return $this;
    }

    public function getKind(): \App\Modules\Pos\Domain\Enum\PaymentKind
    {
        return $this->kind;
    }

    public function setKind(\App\Modules\Pos\Domain\Enum\PaymentKind $kind): self
    {
        $this->kind = $kind;

        return $this;
    }

    public function getMethod(): \App\Modules\Pos\Domain\Enum\PaymentMethod
    {
        return $this->method;
    }

    public function setMethod(\App\Modules\Pos\Domain\Enum\PaymentMethod $method): self
    {
        $this->method = $method;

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

    public function getTendered(): ?float
    {
        return $this->tendered;
    }

    public function setTendered(?float $tendered): self
    {
        $this->tendered = $tendered;

        return $this;
    }

    public function getChangeGiven(): ?float
    {
        return $this->changeGiven;
    }

    public function setChangeGiven(?float $changeGiven): self
    {
        $this->changeGiven = $changeGiven;

        return $this;
    }

    public function getTaxAmount(): float
    {
        return $this->taxAmount;
    }

    public function setTaxAmount(float $taxAmount): self
    {
        $this->taxAmount = $taxAmount;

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

    public function getSource(): string
    {
        return $this->source;
    }

    public function setSource(string $source): self
    {
        $this->source = $source;

        return $this;
    }

    public function getSourceId(): ?string
    {
        return $this->sourceId;
    }

    public function setSourceId(?string $sourceId): self
    {
        $this->sourceId = $sourceId;

        return $this;
    }

    public function getSourceNumber(): ?string
    {
        return $this->sourceNumber;
    }

    public function setSourceNumber(?string $sourceNumber): self
    {
        $this->sourceNumber = $sourceNumber;

        return $this;
    }

    public function getIncomeRole(): string
    {
        return $this->incomeRole;
    }

    public function setIncomeRole(string $incomeRole): self
    {
        $this->incomeRole = $incomeRole;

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

    public function getRefundOf(): ?PosPayment
    {
        return $this->refundOf;
    }

    public function setRefundOf(?PosPayment $refundOf): self
    {
        $this->refundOf = $refundOf;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('refundOf')]
    public function getRefundOfRef(): ?array
    {
        return Ref::of($this->refundOf, ['number' => 'number']);
    }
}
