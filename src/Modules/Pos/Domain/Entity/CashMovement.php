<?php

declare(strict_types=1);

namespace App\Modules\Pos\Domain\Entity;

use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Mouvement d'espèces hors vente pendant une session : apport de monnaie,
 * retrait (remise en banque, coffre), petite dépense payée en caisse.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'pos_movements')]
class CashMovement
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;

    #[ORM\ManyToOne(targetEntity: CashSession::class, inversedBy: 'movements')]
    #[ORM\JoinColumn(name: 'session_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?CashSession $session = null;

    #[ORM\Column(name: 'moved_at', type: Types::DATETIME_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeInterface $movedAt = null;

    #[ORM\Column(name: 'type', type: Types::STRING, length: 30, nullable: false, enumType: \App\Modules\Pos\Domain\Enum\MovementType::class)]
    #[Groups(['summary', 'details'])]
    protected \App\Modules\Pos\Domain\Enum\MovementType $type = \App\Modules\Pos\Domain\Enum\MovementType::WITHDRAWAL;

    #[ORM\Column(name: 'amount', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0.01, minMessage: 'resource.field.min')]
    protected float $amount = 0.0;

    #[ORM\Column(name: 'reason', type: Types::STRING, length: 255, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long_max')]
    protected string $reason = '';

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

    public function getMovedAt(): ?\DateTimeInterface
    {
        return $this->movedAt;
    }

    public function setMovedAt(?\DateTimeInterface $movedAt): self
    {
        $this->movedAt = $movedAt;

        return $this;
    }

    public function getType(): \App\Modules\Pos\Domain\Enum\MovementType
    {
        return $this->type;
    }

    public function setType(\App\Modules\Pos\Domain\Enum\MovementType $type): self
    {
        $this->type = $type;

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

    public function getReason(): string
    {
        return $this->reason;
    }

    public function setReason(string $reason): self
    {
        $this->reason = $reason;

        return $this;
    }
}
