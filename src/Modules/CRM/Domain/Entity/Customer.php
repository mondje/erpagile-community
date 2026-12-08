<?php

namespace App\Modules\CRM\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Enum\CustomerType;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_customers')]
// Unicité par société, comme pour les produits, les devis et les commandes.
// Les colonnes portaient `unique: true`, sans index correspondant en base : le
// schéma allait donc créer des uniques *globaux*, qui interdiraient à deux
// sociétés de la même instance d'avoir un client au même email — l'instance
// étant multi-société par conception.
#[ORM\UniqueConstraint(name: 'uniq_customer_name_company', columns: ['name', 'company_id'])]
#[ORM\UniqueConstraint(name: 'uniq_customer_email_company', columns: ['email', 'company_id'])]
#[ORM\UniqueConstraint(name: 'uniq_customer_phone_company', columns: ['phone', 'company_id'])]
#[ORM\UniqueConstraint(name: 'uniq_customer_phone2_company', columns: ['phone2', 'company_id'])]
#[UniqueEntity(fields: ['name', 'company'], message: 'customer.name.already_used', errorPath: 'name', groups: ['Create', 'Update'])]
#[UniqueEntity(fields: ['phone', 'company'], message: 'customer.phone.already_used', errorPath: 'phone', groups: ['Create', 'Update'])]
#[UniqueEntity(fields: ['email', 'company'], message: 'customer.email.already_used', errorPath: 'email', groups: ['Create', 'Update'])]
class Customer
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'customer.name.required', groups: ['Default'])]
    protected string $name;

    #[ORM\Column(type: 'string', length: 50, nullable: false, enumType: CustomerType::class, options: ['default' => 'individual'])]
    #[Assert\NotNull(message: 'customer.type.required', groups: ['Create', 'Update'])]
    #[Assert\Choice(choices: [CustomerType::COMPANY, CustomerType::INDIVIDUAL], message: 'customer.type.invalid', groups: ['Create', 'Update'])]
    #[Serializer\Groups(['summary', 'details'])]
    protected CustomerType $type;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Email(message: 'customer.email.invalid')]
    #[Assert\NotNull(message: 'customer.email.required', groups: ['Default'])]
    protected string $email;

    #[ORM\Column(type: Types::STRING, length: 20, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $phone = null;

    #[ORM\Column(type: Types::STRING, length: 20, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $phone2 = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $address = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $address2 = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $website = null;

    /** Identifiant fiscal du client (numéro de compte contribuable…), libellé du pays de la société. */
    #[ORM\Column(name: 'tax_id', type: Types::STRING, length: 50, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $taxId = null;

    #[ORM\Column(type: Types::STRING, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $logo = null;

    #[ORM\OneToMany(targetEntity: Contact::class, mappedBy: 'customer', cascade: ['persist', 'remove'])]
    #[Serializer\Groups(['summary'])]
    protected Collection $contacts;

    #[ORM\OneToMany(targetEntity: CustomerInteraction::class, mappedBy: 'customer', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Serializer\Groups(['details'])]
    protected Collection $interactions;

    #[ORM\OneToMany(targetEntity: Lead::class, mappedBy: 'customer')]
    #[Serializer\Groups(['details'])]
    protected Collection $leads;

    public function __construct()
    {
        $this->contacts = new ArrayCollection();
        $this->interactions = new ArrayCollection();
        $this->leads = new ArrayCollection();
        $this->type = CustomerType::INDIVIDUAL;
    }

    // Getters et Setters
    public function getName(): string
    {
        return $this->name;
    }

    public function setName(string $name): self
    {
        $this->name = $name;

        return $this;
    }

    public function getType(): CustomerType
    {
        return $this->type;
    }

    public function setType(CustomerType $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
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

    public function getPhone2(): ?string
    {
        return $this->phone2;
    }

    public function setPhone2(?string $phone2): self
    {
        $this->phone2 = $phone2;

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

    public function getTaxId(): ?string
    {
        return $this->taxId;
    }

    public function setTaxId(?string $taxId): self
    {
        $this->taxId = '' === trim((string) $taxId) ? null : trim((string) $taxId);

        return $this;
    }

    public function setWebsite(?string $website): self
    {
        $this->website = $website;

        return $this;
    }

    public function getLogo(): ?string
    {
        return $this->logo;
    }

    public function setLogo(?string $logo): self
    {
        $this->logo = $logo;

        return $this;
    }

    /**
     * @return Collection<int, Contact>
     */
    public function getContacts(): Collection
    {
        return $this->contacts;
    }

    /**
     * @return Collection<int, CustomerInteraction>
     */
    public function getInteractions(): Collection
    {
        return $this->interactions;
    }

    public function setContact(Contact $contact): self
    {
        if (!$this->contacts->contains($contact)) {
            $this->contacts[] = $contact;
            $contact->setCustomer($this);
        }

        return $this;
    }

    public function removeContact(Contact $contact): self
    {
        if ($this->contacts->removeElement($contact)) {
            if ($contact->getCustomer() === $this) {
                $contact->setCustomer($this);
            }
        }

        return $this;
    }

    public function setInteractions(CustomerInteraction $interaction): self
    {
        if (!$this->interactions->contains($interaction)) {
            $this->interactions[] = $interaction;
            $interaction->setCustomer($this);
        }

        return $this;
    }

    public function removeInteraction(CustomerInteraction $interaction): self
    {
        if ($this->interactions->removeElement($interaction)) {
            if ($interaction->getCustomer() === $this) {
                $interaction->setCustomer($this);
            }
        }

        return $this;
    }

    /**
     * Get leads.
     */
    public function getLeads(): Collection
    {
        return $this->leads;
    }

    /**
     * Set leads.
     */
    public function setLeads(Collection $leads): self
    {
        $this->leads = $leads;

        return $this;
    }

    public function __toString(): string
    {
        return $this->name;
    }
}
