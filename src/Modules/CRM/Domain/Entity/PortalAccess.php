<?php

declare(strict_types=1);

namespace App\Modules\CRM\Domain\Entity;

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
 * Accès d'une personne d'un client au portail : son adresse email reçoit un
 * lien de connexion (aucun mot de passe). Elle voit les pièces de ce client
 * seulement : devis, commandes, factures, contrats, tickets.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'crm_portal_accesses')]
#[ORM\UniqueConstraint(name: 'uniq_crm_portal_email', columns: ['company_id', 'email'])]
class PortalAccess
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: Customer::class)]
    #[ORM\JoinColumn(name: 'customer_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    #[Assert\NotNull(message: 'resource.field.required')]
    protected ?Customer $customer = null;

    #[ORM\Column(name: 'email', type: Types::STRING, length: 180)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotBlank(message: 'resource.field.required')]
    #[Assert\Email(message: 'resource.field.email')]
    #[Assert\Length(max: 180, maxMessage: 'resource.field.too_long')]
    protected string $email = '';

    #[ORM\Column(name: 'name', type: Types::STRING, length: 150, nullable: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Length(max: 150, maxMessage: 'resource.field.too_long')]
    protected ?string $name = null;

    #[ORM\Column(name: 'enabled', type: Types::BOOLEAN)]
    #[Groups(['summary', 'details'])]
    protected bool $enabled = true;

    #[ORM\Column(name: 'invited_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeImmutable $invitedAt = null;

    #[ORM\Column(name: 'last_login_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTimeImmutable $lastLoginAt = null;

    public function getCustomer(): ?Customer
    {
        return $this->customer;
    }

    public function setCustomer(?Customer $customer): self
    {
        $this->customer = $customer;

        return $this;
    }

    #[Groups(['summary', 'details'])]
    #[SerializedName('customer')]
    public function getCustomerRef(): ?array
    {
        return Ref::of($this->customer, ['name' => 'name']);
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): self
    {
        $this->email = mb_strtolower(trim($email));

        return $this;
    }

    public function getName(): ?string
    {
        return $this->name;
    }

    public function setName(?string $name): self
    {
        $this->name = '' === trim((string) $name) ? null : trim((string) $name);

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $enabled): self
    {
        $this->enabled = $enabled;

        return $this;
    }

    public function getInvitedAt(): ?\DateTimeImmutable
    {
        return $this->invitedAt;
    }

    public function markInvited(): self
    {
        $this->invitedAt = new \DateTimeImmutable();

        return $this;
    }

    public function getLastLoginAt(): ?\DateTimeImmutable
    {
        return $this->lastLoginAt;
    }

    public function markLoggedIn(): self
    {
        $this->lastLoginAt = new \DateTimeImmutable();

        return $this;
    }
}
