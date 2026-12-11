<?php

declare(strict_types=1);

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\ORM\Mapping as ORM;

/**
 * Licence en cours d'un module sur abonnement, telle qu'activée sur cette
 * instance. Le jeton signé est gardé tel quel : il reste la preuve, les autres
 * colonnes n'en sont qu'une lecture.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'module_licenses')]
#[ORM\UniqueConstraint(name: 'uniq_module_licenses_module', columns: ['module_code'])]
class ModuleLicense
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\Column(name: 'module_code', length: 40)]
    private string $moduleCode;

    #[ORM\Column(name: 'license_id', length: 64)]
    private string $licenseId;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $customer = null;

    #[ORM\Column(name: 'issued_at', type: 'date_immutable')]
    private \DateTimeImmutable $issuedAt;

    #[ORM\Column(name: 'expires_at', type: 'date_immutable')]
    private \DateTimeImmutable $expiresAt;

    #[ORM\Column(name: 'grace_days', type: 'integer')]
    private int $graceDays = 0;

    #[ORM\Column(type: 'text')]
    private string $token;

    /** Free trial granted by the Marketplace (no grace after its end). */
    #[ORM\Column(name: 'is_trial', options: ['default' => false])]
    private bool $trial = false;

    /** End of validity of the token itself (short-lived licences renewed online); null: none. */
    #[ORM\Column(name: 'valid_until', type: 'date_immutable', nullable: true)]
    private ?\DateTimeImmutable $validUntil = null;

    public function __construct(string $moduleCode)
    {
        $this->moduleCode = $moduleCode;
    }

    public function getModuleCode(): string
    {
        return $this->moduleCode;
    }

    public function getLicenseId(): string
    {
        return $this->licenseId;
    }

    public function getCustomer(): ?string
    {
        return $this->customer;
    }

    public function getIssuedAt(): \DateTimeImmutable
    {
        return $this->issuedAt;
    }

    public function getExpiresAt(): \DateTimeImmutable
    {
        return $this->expiresAt;
    }

    public function getGraceDays(): int
    {
        return $this->graceDays;
    }

    public function getToken(): string
    {
        return $this->token;
    }

    public function isTrial(): bool
    {
        return $this->trial;
    }

    public function getValidUntil(): ?\DateTimeImmutable
    {
        return $this->validUntil;
    }

    public function apply(string $licenseId, ?string $customer, \DateTimeImmutable $issuedAt, \DateTimeImmutable $expiresAt, int $graceDays, string $token, bool $trial = false, ?\DateTimeImmutable $validUntil = null): self
    {
        $this->trial = $trial;
        $this->validUntil = $validUntil;
        $this->licenseId = $licenseId;
        $this->customer = $customer;
        $this->issuedAt = $issuedAt;
        $this->expiresAt = $expiresAt;
        $this->graceDays = $graceDays;
        $this->token = $token;

        return $this;
    }
}
