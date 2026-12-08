<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Fournisseur : coordonnées, conditions de paiement et devise de facturation.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'pur_suppliers')]
#[ORM\UniqueConstraint(name: 'uniq_pur_supplier_name_company', columns: ['name', 'company_id'])]
class Supplier
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'name', type: Types::STRING, length: 200, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Length(max: 200, maxMessage: 'resource.field.too_long')]
    protected string $name = '';

    #[ORM\Column(name: 'contact_name', type: Types::STRING, length: 150, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected ?string $contactName = null;

    #[ORM\Column(name: 'email', type: Types::STRING, length: 180, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Email(message: 'resource.field.email')]
    #[Assert\Length(max: 180, maxMessage: 'resource.field.too_long')]
    protected ?string $email = null;

    #[ORM\Column(name: 'phone', type: Types::STRING, length: 30, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 30, maxMessage: 'resource.field.too_long')]
    protected ?string $phone = null;

    #[ORM\Column(name: 'website', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['details'])]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected ?string $website = null;

    #[ORM\Column(name: 'address', type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 255, maxMessage: 'resource.field.too_long')]
    protected ?string $address = null;

    #[ORM\Column(name: 'city', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $city = null;

    #[ORM\Column(name: 'country', type: Types::STRING, length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 100, maxMessage: 'resource.field.too_long')]
    protected ?string $country = null;

    #[ORM\Column(name: 'tax_id', type: Types::STRING, length: 50, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 50, maxMessage: 'resource.field.too_long')]
    protected ?string $taxId = null;

    #[ORM\Column(name: 'payment_term_days', type: Types::INTEGER, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Range(min: 0, max: 365, notInRangeMessage: 'resource.field.between')]
    protected int $paymentTermDays = 30;

    #[ORM\Column(name: 'currency', type: Types::STRING, length: 3, nullable: false)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 3, maxMessage: 'resource.field.too_long')]
    protected string $currency = 'XOF';

    #[ORM\Column(name: 'active', type: Types::BOOLEAN, nullable: false)]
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
        $this->name = $name;

        return $this;
    }

    public function getContactName(): ?string
    {
        return $this->contactName;
    }

    public function setContactName(?string $contactName): self
    {
        $this->contactName = $contactName;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $email): self
    {
        $this->email = $email;

        return $this;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function setPhone(?string $phone): self
    {
        $this->phone = $phone;

        return $this;
    }

    public function getWebsite(): ?string
    {
        return $this->website;
    }

    public function setWebsite(?string $website): self
    {
        $this->website = $website;

        return $this;
    }

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): self
    {
        $this->address = $address;

        return $this;
    }

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): self
    {
        $this->city = $city;

        return $this;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): self
    {
        $this->country = $country;

        return $this;
    }

    public function getTaxId(): ?string
    {
        return $this->taxId;
    }

    public function setTaxId(?string $taxId): self
    {
        $this->taxId = $taxId;

        return $this;
    }

    public function getPaymentTermDays(): int
    {
        return $this->paymentTermDays;
    }

    public function setPaymentTermDays(int $paymentTermDays): self
    {
        $this->paymentTermDays = $paymentTermDays;

        return $this;
    }

    public function getCurrency(): string
    {
        return $this->currency;
    }

    public function setCurrency(string $currency): self
    {
        $this->currency = $currency;

        return $this;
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
}
