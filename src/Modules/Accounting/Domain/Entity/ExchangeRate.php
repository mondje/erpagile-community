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
 * Cours d'une devise étrangère à une date : combien d'unités de la devise de
 * la société vaut une unité de la devise (1 USD = 605,25 XOF → rate 605.25).
 * Le cours applicable à une date est le dernier saisi à cette date ou avant.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'acc_exchange_rates')]
#[ORM\UniqueConstraint(name: 'uniq_acc_rate_currency_date_company', columns: ['currency', 'rate_date', 'company_id'])]
class ExchangeRate
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Currency(message: 'accounting.fx.currency_invalid')]
    protected string $currency = '';

    #[ORM\Column(name: 'rate_date', type: Types::DATE_MUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?\DateTimeInterface $rateDate = null;

    #[ORM\Column(name: 'rate', type: 'numeric_float', precision: 18, scale: 8)]
    #[Groups(['summary', 'details'])]
    #[Assert\Positive(message: 'accounting.fx.rate_positive')]
    protected float $rate = 0.0;

    #[ORM\Column(name: 'source', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $source = null;

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = strtoupper(trim($currency));

        return $this;
    }

    public function getRateDate(): ?\DateTimeInterface
    {
        return $this->rateDate;
    }

    public function setRateDate(?\DateTimeInterface $rateDate): self
    {
        $this->rateDate = $rateDate;

        return $this;
    }

    public function getRate(): float
    {
        return $this->rate;
    }

    public function setRate(float $rate): self
    {
        $this->rate = $rate;

        return $this;
    }

    public function getSource(): ?string
    {
        return $this->source;
    }

    public function setSource(?string $source): self
    {
        $this->source = $source;

        return $this;
    }
}
