<?php

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Table(name: 'companies')]
#[ORM\Entity]
#[UniqueEntity(fields: 'name', message: 'company.name.already_used', errorPath: '[name]', groups: ['Create', 'Update'])]
#[Serializer\Groups(['summary'])]
class Company
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\Column(type: 'string', length: 255, unique: true, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'company.name.required', groups: ['Default'])]
    protected string $name;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $description = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $email = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $phone = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $address = null;

    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $address2 = null;

    #[ORM\Column(type: 'string', length: 255, unique: false, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $website = null;

    /** Ville, imprimé sur les documents (factures, devis, bons de commande). */
    #[ORM\Column(type: 'string', length: 120, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $city = null;

    /** Pays, imprimé sur les documents (factures, devis, bons de commande). */
    #[ORM\Column(type: 'string', length: 120, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $country = null;

    /**
     * Pays de la société (ISO 3166-1 alpha-2). Désigne son pack pays :
     * référentiel comptable, taxes, identifiants légaux, régime de paie.
     */
    #[ORM\Column(name: 'country_code', type: 'string', length: 2, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Country(message: 'company.country_code.invalid', groups: ['Default', 'Create', 'Update'])]
    protected ?string $countryCode = null;

    /** Devise de tenue des comptes (ISO 4217) ; à défaut, celle du pays. */
    #[ORM\Column(type: 'string', length: 3, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Currency(message: 'company.currency.invalid', groups: ['Default', 'Create', 'Update'])]
    protected ?string $currency = null;

    /** N° compte contribuable (NCC), imprimé sur les documents (factures, devis, bons de commande). */
    #[ORM\Column(type: 'string', length: 60, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $taxId = null;

    /** RCCM, imprimé sur les documents (factures, devis, bons de commande). */
    #[ORM\Column(type: 'string', length: 80, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $tradeRegister = null;

    /** Régime d'imposition, imprimé sur les documents (factures, devis, bons de commande). */
    #[ORM\Column(type: 'string', length: 80, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $taxRegime = null;

    /** Coordonnées bancaires, imprimé sur les documents (factures, devis, bons de commande). */
    #[ORM\Column(type: 'text', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $bankDetails = null;

    /** Mentions de pied de page, imprimé sur les documents (factures, devis, bons de commande). */
    #[ORM\Column(type: 'text', nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $documentFooter = null;

    /** Logo imprimé en tête des documents (chemin public, /uploads/logos/…). */
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $logo = null;

    public function getLogo(): ?string
    {
        return $this->logo;
    }

    public function setLogo(?string $logo): self
    {
        $this->logo = $logo;

        return $this;
    }

    public function __construct()
    {
        $this->description = '';
        $this->address = '';
        $this->website = null;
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

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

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

    public function getAddress(): ?string
    {
        return $this->address;
    }

    public function setAddress(?string $address): self
    {
        $this->address = $address;

        return $this;
    }

    public function getAddress2(): ?string
    {
        return $this->address2;
    }

    public function setAddress2(?string $address2): self
    {
        $this->address2 = $address2;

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

    public function getCity(): ?string
    {
        return $this->city;
    }

    public function setCity(?string $city): self
    {
        $this->city = null === $city || '' === trim($city) ? null : trim($city);

        return $this;
    }

    public function getCountry(): ?string
    {
        return $this->country;
    }

    public function setCountry(?string $country): self
    {
        $this->country = null === $country || '' === trim($country) ? null : trim($country);

        return $this;
    }

    public function getCountryCode(): ?string
    {
        return $this->countryCode;
    }

    public function setCountryCode(?string $countryCode): self
    {
        $code = strtoupper(trim((string) $countryCode));
        $this->countryCode = '' === $code ? null : $code;

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(?string $currency): self
    {
        $code = strtoupper(trim((string) $currency));
        $this->currency = '' === $code ? null : $code;

        return $this;
    }

    public function getTaxId(): ?string
    {
        return $this->taxId;
    }

    public function setTaxId(?string $taxId): self
    {
        $this->taxId = null === $taxId || '' === trim($taxId) ? null : trim($taxId);

        return $this;
    }

    public function getTradeRegister(): ?string
    {
        return $this->tradeRegister;
    }

    public function setTradeRegister(?string $tradeRegister): self
    {
        $this->tradeRegister = null === $tradeRegister || '' === trim($tradeRegister) ? null : trim($tradeRegister);

        return $this;
    }

    public function getTaxRegime(): ?string
    {
        return $this->taxRegime;
    }

    public function setTaxRegime(?string $taxRegime): self
    {
        $this->taxRegime = null === $taxRegime || '' === trim($taxRegime) ? null : trim($taxRegime);

        return $this;
    }

    public function getBankDetails(): ?string
    {
        return $this->bankDetails;
    }

    public function setBankDetails(?string $bankDetails): self
    {
        $this->bankDetails = null === $bankDetails || '' === trim($bankDetails) ? null : trim($bankDetails);

        return $this;
    }

    public function getDocumentFooter(): ?string
    {
        return $this->documentFooter;
    }

    public function setDocumentFooter(?string $documentFooter): self
    {
        $this->documentFooter = null === $documentFooter || '' === trim($documentFooter) ? null : trim($documentFooter);

        return $this;
    }
}
