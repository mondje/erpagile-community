<?php

namespace App\Modules\CRM\Domain\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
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
#[ORM\Table(name: 'crm_contacts')]
// Unicité par société : l'instance héberge plusieurs sociétés, et un unique
// global empêcherait l'une d'employer une valeur déjà prise par une autre.
#[ORM\UniqueConstraint(name: 'uniq_contact_email_company', columns: ['email', 'company_id'])]
#[UniqueEntity(fields: ['email', 'company'], message: 'contact.email.already_used', errorPath: 'email', groups: ['Create', 'Update'])]
#[UniqueEntity(fields: ['phone', 'company'], message: 'contact.phone.already_used', errorPath: 'phone', groups: ['Create', 'Update'])]
class Contact
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'first_name', type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'contact.first_name.required', groups: ['Default'])]
    protected string $firstName;

    #[ORM\Column(name: 'last_name', type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'contact.last_name.required', groups: ['Default'])]
    protected string $lastName;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\Email(message: 'contact.email.invalid')]
    #[Assert\NotNull(message: 'contact.email.required', groups: ['Default'])]
    protected string $email;

    #[ORM\Column(type: Types::STRING, length: 20, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $phone = null;

    #[ORM\Column(type: Types::STRING, length: 100, nullable: true)]
    #[Serializer\Groups(['summary', 'details'])]
    protected ?string $position = null;

    #[ORM\ManyToOne(targetEntity: Customer::class, inversedBy: 'contacts')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected Customer $customer;

    #[ORM\OneToMany(targetEntity: CustomerInteraction::class, mappedBy: 'contact', cascade: ['persist', 'remove'], orphanRemoval: true)]
    protected Collection $interactions;

    #[ORM\OneToMany(targetEntity: Lead::class, mappedBy: 'contact')]
    #[Serializer\Groups(['details'])]
    protected Collection $leads;

    /**
     * Getters and Setters.
     */

    /**
     * Nom affichable, exposé à la sérialisation : les descripteurs de vues et les
     * champs de relation s'appuient sur `fullName` comme libellé d'un contact.
     */
    /** Client du contact (identifiant et nom) : listes, cartes et fiche. */
    #[Serializer\Groups(['summary', 'details'])]
    #[Serializer\SerializedName('customer')]
    public function getCustomerRef(): ?array
    {
        return isset($this->customer) ? \App\Shared\Ref::of($this->customer) : null;
    }

    #[Serializer\Groups(['summary', 'details'])]
    public function getFullName(): string
    {
        return $this->firstName.' '.$this->lastName;
    }

    public function getFirstName(): string
    {
        return $this->firstName;
    }

    public function setFirstName(string $firstName): self
    {
        $this->firstName = $firstName;

        return $this;
    }

    public function getLastName(): string
    {
        return $this->lastName;
    }

    public function setLastName(string $lastName): self
    {
        $this->lastName = $lastName;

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

    public function getCustomer(): Customer
    {
        return $this->customer;
    }

    public function getPosition(): ?string
    {
        return $this->position;
    }

    public function setPosition(?string $position): self
    {
        $this->position = $position;

        return $this;
    }

    public function __construct()
    {
        $this->interactions = new ArrayCollection();
    }

    /**
     * @return Collection<int, CustomerInteraction>
     */
    public function getInteractions(): Collection
    {
        return $this->interactions;
    }

    public function setCustomer(Customer $customer): self
    {
        $this->customer = $customer;

        return $this;
    }

    public function setInteractions(CustomerInteraction $interaction): self
    {
        if (!$this->interactions->contains($interaction)) {
            $this->interactions[] = $interaction;
            $interaction->setContact($this);
        }

        return $this;
    }

    public function removeInteraction(CustomerInteraction $interaction): self
    {
        if ($this->interactions->removeElement($interaction)) {
            if ($interaction->getContact() === $this) {
                $interaction->setContact($this);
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
}
