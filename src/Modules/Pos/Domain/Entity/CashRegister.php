<?php

declare(strict_types=1);

namespace App\Modules\Pos\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\Common\Collections\Criteria;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Caisse (poste d'encaissement) : un comptoir, un bar, une réception, une
 * billetterie. Elle porte au plus une session ouverte à la fois, le fond de
 * caisse proposé à l'ouverture et la mise en page de ses tickets.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'pos_registers')]
#[ORM\UniqueConstraint(name: 'uniq_pos_register_code_company', columns: ['code', 'company_id'])]
class CashRegister
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 100, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long_max')]
    protected string $name = '';

    #[ORM\Column(name: 'code', type: Types::STRING, length: 20, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 20, maxMessage: 'resource.field.too_long_max')]
    protected string $code = '';

    #[ORM\Column(name: 'location', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long_max')]
    protected ?string $location = null;

    #[ORM\Column(name: 'default_float', type: 'numeric_float', precision: 15, scale: 2, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, minMessage: 'resource.field.min')]
    protected float $defaultFloat = 0.0;

    #[ORM\Column(name: 'paper_width', type: Types::SMALLINT, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Choice(choices: [58, 80], message: 'pos.register.paper_width')]
    protected int $paperWidth = 80;

    #[ORM\Column(name: 'receipt_header', type: Types::TEXT, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $receiptHeader = null;

    #[ORM\Column(name: 'receipt_footer', type: Types::TEXT, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $receiptFooter = null;

    #[ORM\Column(name: 'color', type: Types::STRING, length: 20, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 20, maxMessage: 'resource.field.too_long_max')]
    protected ?string $color = null;

    #[ORM\Column(name: 'active', type: Types::BOOLEAN, nullable: false)]
    #[Groups(['summary', 'details'])]
    protected bool $active = true;

    /** @var Collection<int, CashSession> */
    #[ORM\OneToMany(targetEntity: CashSession::class, mappedBy: 'register', fetch: 'EXTRA_LAZY')]
    protected Collection $sessions;

    /** Session ouverte mémorisée (false = pas encore cherchée). */
    private CashSession|false|null $openSession = false;

    public function __construct()
    {
        $this->sessions = new ArrayCollection();
    }

    /** Session ouverte de la caisse, s'il y en a une. */
    public function getOpenSession(): ?CashSession
    {
        if (false === $this->openSession) {
            $found = $this->sessions->matching(
                Criteria::create()->where(Criteria::expr()->eq('status', \App\Modules\Pos\Domain\Enum\SessionStatus::OPEN))->setMaxResults(1)
            )->first();
            $this->openSession = $found ?: null;
        }

        return $this->openSession;
    }

    /** Oublie la session mémorisée (après une ouverture ou une fermeture). */
    public function refreshSession(): void
    {
        $this->openSession = false;
    }

    #[Groups(['summary', 'details'])]
    public function getIsOpen(): bool
    {
        return null !== $this->getOpenSession();
    }

    #[Groups(['summary', 'details'])]
    public function getCurrentSession(): ?array
    {
        $session = $this->getOpenSession();

        return $session ? ['id' => (string) $session->getId(), 'number' => $session->getNumber(), 'cashier' => $session->getCashierName(), 'openedAt' => $session->getOpenedAt()?->format(\DateTimeInterface::ATOM)] : null;
    }

    /** @return Collection<int, CashSession> */
    public function getSessions(): Collection
    {
        return $this->sessions;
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

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): self
    {
        $this->code = $code;

        return $this;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): self
    {
        $this->location = $location;

        return $this;
    }

    public function getDefaultFloat(): float
    {
        return $this->defaultFloat;
    }

    public function setDefaultFloat(float $defaultFloat): self
    {
        $this->defaultFloat = $defaultFloat;

        return $this;
    }

    public function getPaperWidth(): int
    {
        return $this->paperWidth;
    }

    public function setPaperWidth(int $paperWidth): self
    {
        $this->paperWidth = $paperWidth;

        return $this;
    }

    public function getReceiptHeader(): ?string
    {
        return $this->receiptHeader;
    }

    public function setReceiptHeader(?string $receiptHeader): self
    {
        $this->receiptHeader = $receiptHeader;

        return $this;
    }

    public function getReceiptFooter(): ?string
    {
        return $this->receiptFooter;
    }

    public function setReceiptFooter(?string $receiptFooter): self
    {
        $this->receiptFooter = $receiptFooter;

        return $this;
    }

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): self
    {
        $this->color = $color;

        return $this;
    }

    public function getActive(): bool
    {
        return $this->active;
    }

    public function setActive(bool $active): self
    {
        $this->active = $active;

        return $this;
    }
}
