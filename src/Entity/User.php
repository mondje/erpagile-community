<?php

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Behavior\Translatable;
use App\Shared\Enum\UserType;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Serializer\Annotation\Groups;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'users')]
#[UniqueEntity(fields: 'email', message: 'user.email.already_used', errorPath: '[email]', groups: ['Create', 'Update'])]
#[UniqueEntity(fields: 'phone', message: 'user.phone.already_used', errorPath: '[phone]', groups: ['Create', 'Update'])]
#[UniqueEntity(fields: 'username', message: 'user.username.already_used', errorPath: '[username]', groups: ['Create', 'Update'])]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use Identifiable;
    use TimestampableEntity;
    use Translatable;

    #[ORM\Column(name: 'first_name', type: Types::STRING, length: 255)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'user.first_name.required', groups: ['Default'])]
    protected string $firstName;

    #[ORM\Column(name: 'last_name', type: Types::STRING, length: 255)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'user.last_name.required', groups: ['Default'])]
    protected string $lastName;

    #[ORM\Column(type: Types::STRING, length: 255, unique: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\Email(message: 'user.email.invalid', groups: ['Default'])]
    #[Assert\NotNull(message: 'user.email.required', groups: ['Default'])]
    protected string $email;

    #[ORM\Column(type: Types::STRING, length: 20, unique: true, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $phone = null;

    #[ORM\Column(name: 'job_title', type: Types::STRING, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $jobTitle = null;

    #[ORM\ManyToMany(targetEntity: Department::class)]
    #[ORM\JoinTable(name: 'user_departments')]
    #[Groups(['details'])]
    protected Collection $departments;

    #[ORM\Column(type: Types::STRING, length: 255, unique: true)]
    #[Groups(['summary', 'details'])]
    #[Assert\NotNull(message: 'user.username.required', groups: ['Default'])]
    protected string $username;

    #[ORM\OneToMany(targetEntity: UserModuleAccess::class, mappedBy: 'user', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[Groups(['summary', 'details'])]
    protected Collection $modules;

    /**
     * Empreinte du mot de passe. La règle de robustesse s'applique au mot de
     * passe en clair, avant hachage : voir App\Security\PasswordPolicy.
     */
    #[ORM\Column(type: Types::STRING, length: 255)]
    #[Assert\NotBlank(message: 'user.password.required', groups: ['Default'])]
    protected string $password;

    /** Empreinte SHA-256 du jeton de réinitialisation en cours (jamais le jeton lui-même). */
    #[ORM\Column(name: 'reset_token_hash', type: Types::STRING, length: 64, nullable: true)]
    protected ?string $resetTokenHash = null;

    #[ORM\Column(name: 'reset_token_expires_at', type: 'datetime_immutable', nullable: true)]
    protected ?\DateTimeImmutable $resetTokenExpiresAt = null;

    /** Double authentification : secret TOTP chiffré (App\Security\TwoFactor\SecretBox), jamais sérialisé. */
    #[ORM\Column(name: 'totp_secret', type: 'string', length: 255, nullable: true)]
    protected ?string $totpSecret = null;

    #[ORM\Column(name: 'totp_enabled_at', type: 'datetime_immutable', nullable: true)]
    protected ?\DateTimeImmutable $totpEnabledAt = null;

    /** @var list<string>|null empreintes SHA-256 des codes de secours restants */
    #[ORM\Column(name: 'totp_recovery_codes', type: 'json', nullable: true)]
    protected ?array $totpRecoveryCodes = null;

    /** Dernière modification du mot de passe : les jetons JWT antérieurs sont refusés. */
    #[ORM\Column(name: 'password_changed_at', type: 'datetime_immutable', nullable: true)]
    protected ?\DateTimeImmutable $passwordChangedAt = null;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    #[Groups(['details'])]
    protected ?string $address = null;

    #[ORM\Column(name: 'birth_date', type: 'datetime', nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?\DateTime $birthDate = null;

    #[ORM\Column(name: 'user_type', type: Types::STRING, enumType: UserType::class, options: ['default' => 'user'])]
    #[Groups(['summary', 'details'])]
    protected UserType $userType;

    #[ORM\Column(name: 'profile_picture', type: 'string', length: 255, unique: true, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $profilePicture = null;

    #[ORM\Column(name: 'is_active', type: 'boolean', options: ['default' => true])]
    #[Groups(['summary', 'details'])]
    protected bool $isActive = true;

    #[ORM\ManyToMany(targetEntity: Company::class)]
    #[ORM\JoinTable(name: 'user_authorized_companies')]
    #[Assert\Count(min: 1, minMessage: 'user.company.at_least_one', groups: ['Create', 'Update'])]
    #[Groups(['details'])]
    protected Collection $authorizedCompanies;

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(name: 'default_company_id', nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?Company $defaultCompany = null;

    public function __construct()
    {
        $this->modules = new ArrayCollection();
        $this->authorizedCompanies = new ArrayCollection();
        $this->departments = new ArrayCollection();
        $this->userType = UserType::USER;
    }

    // -------------------------------------------------------------------------
    // Identity
    // -------------------------------------------------------------------------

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

    public function getJobTitle(): ?string
    {
        return $this->jobTitle;
    }

    public function setJobTitle(?string $jobTitle): self
    {
        $this->jobTitle = $jobTitle;

        return $this;
    }

    public function getUsername(): string
    {
        return $this->username;
    }

    public function setUsername(string $username): self
    {
        $this->username = $username;

        return $this;
    }

    public function getResetTokenHash(): ?string
    {
        return $this->resetTokenHash;
    }

    public function getResetTokenExpiresAt(): ?\DateTimeImmutable
    {
        return $this->resetTokenExpiresAt;
    }

    public function setResetToken(?string $hash, ?\DateTimeImmutable $expiresAt): self
    {
        $this->resetTokenHash = $hash;
        $this->resetTokenExpiresAt = $expiresAt;

        return $this;
    }

    public function getPasswordChangedAt(): ?\DateTimeImmutable
    {
        return $this->passwordChangedAt;
    }

    /** Nouveau mot de passe (déjà haché) : invalide tout jeton de réinitialisation. */
    public function changePassword(string $hash): self
    {
        $this->password = $hash;
        $this->passwordChangedAt = new \DateTimeImmutable();
        $this->resetTokenHash = null;
        $this->resetTokenExpiresAt = null;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): self
    {
        $this->password = $password;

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

    public function getBirthDate(): ?\DateTime
    {
        return $this->birthDate;
    }

    public function setBirthDate(?\DateTime $birthDate): self
    {
        $this->birthDate = $birthDate;

        return $this;
    }

    public function getUserType(): UserType
    {
        return $this->userType;
    }

    public function setUserType(UserType $userType): self
    {
        $this->userType = $userType;

        return $this;
    }

    public function getProfilePicture(): ?string
    {
        return $this->profilePicture;
    }

    public function setProfilePicture(?string $profilePicture): self
    {
        $this->profilePicture = $profilePicture;

        return $this;
    }

    /**
     * Photo de profil (chemin public) : celle choisie par l'utilisateur, ou
     * celle de sa fiche d'employé quand les RH l'y ont reliée.
     */
    #[Groups(['summary', 'details'])]
    public function getPhoto(): ?string
    {
        return $this->profilePicture;
    }

    /** Photo reprise de la fiche d'employé (remplaçable par une photo choisie par l'utilisateur). */
    public function hasEmployeePhoto(): bool
    {
        return null !== $this->profilePicture && str_starts_with($this->profilePicture, '/uploads/employees/');
    }

    public function isActive(): bool
    {
        return $this->isActive;
    }

    public function setIsActive(bool $isActive): self
    {
        $this->isActive = $isActive;

        return $this;
    }

    public function isAdmin(): bool
    {
        return UserType::ADMIN === $this->userType;
    }

    // -------------------------------------------------------------------------
    // UserInterface
    // -------------------------------------------------------------------------

    public function getRoles(): array
    {
        $roles = ['ROLE_USER'];
        if ($this->isAdmin()) {
            $roles[] = 'ROLE_ADMIN';
        }

        return array_values(array_unique($roles));
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    public function eraseCredentials(): void
    {
    }

    // -------------------------------------------------------------------------
    // Departments
    // -------------------------------------------------------------------------

    /** @return Collection<int, Department> */
    public function getDepartments(): Collection
    {
        return $this->departments;
    }

    public function setDepartments(iterable $departments): self
    {
        $this->departments = new ArrayCollection();
        foreach ($departments as $d) {
            $this->addDepartment($d);
        }

        return $this;
    }

    public function addDepartment(Department $department): self
    {
        if (!$this->departments->contains($department)) {
            $this->departments->add($department);
        }

        return $this;
    }

    public function removeDepartment(Department $department): self
    {
        $this->departments->removeElement($department);

        return $this;
    }

    #[Assert\Callback]
    public function validateDepartmentsCompany(ExecutionContextInterface $context): void
    {
        if ($this->isAdmin()) {
            return;
        }
        foreach ($this->departments as $department) {
            $company = $department->getCompany();
            if (!$company || !$this->authorizedCompanies->contains($company)) {
                $context->buildViolation('user.department_company_not_authorized')
                    ->atPath('departments')
                    ->setTranslationDomain('errors')
                    ->addViolation();

                return;
            }
        }
    }

    public function getDepartmentsArray(): array
    {
        return $this->departments->toArray();
    }

    // -------------------------------------------------------------------------
    // Module accesses
    // -------------------------------------------------------------------------

    /** @return Collection<int, UserModuleAccess> */
    public function getModules(): Collection
    {
        return $this->modules;
    }

    public function addModule(UserModuleAccess $moduleAccess): self
    {
        if (!$this->modules->contains($moduleAccess)) {
            $this->modules->add($moduleAccess);
            $moduleAccess->setUser($this);
        }

        return $this;
    }

    public function removeModule(UserModuleAccess $moduleAccess): self
    {
        if ($this->modules->removeElement($moduleAccess)) {
            if ($moduleAccess->getUser() === $this) {
                $moduleAccess->setUser(null);
            }
        }

        return $this;
    }

    public function getModuleAccess(string $moduleCode): ?UserModuleAccess
    {
        foreach ($this->modules as $access) {
            if ($access->getModule()->getCode() === $moduleCode) {
                return $access;
            }
        }

        return null;
    }

    // -------------------------------------------------------------------------
    // Permissions
    // -------------------------------------------------------------------------

    public function hasPermission(string $permission, ?string $moduleCode = null): bool
    {
        if ($this->isAdmin()) {
            return true;
        }

        $permission = trim($permission);

        $accessHierarchy = [
            'NONE' => [],
            // export : lire des données, c'est pouvoir les emporter.
            'READ' => ['view', 'list', 'read', 'get', 'export'],
            'WRITE' => ['view', 'list', 'read', 'get', 'export', 'create', 'add', 'edit', 'update', 'write'],
            // Décider (approuver une absence, comptabiliser une facture) relève de
            // l'administration du module, pas de la simple écriture.
            'ADMIN' => ['view', 'list', 'read', 'get', 'export', 'create', 'add', 'edit', 'update', 'write', 'delete', 'manage', 'configure', 'admin', 'approve', 'validate', 'post', 'confirm'],
        ];

        foreach ($this->modules as $access) {
            // Filtre par module si précisé
            if (null !== $moduleCode && $access->getModule()->getCode() !== $moduleCode) {
                continue;
            }

            $level = strtoupper($access->getAccessLevel() ?? 'NONE');
            $allowedVerbs = $accessHierarchy[$level] ?? [];

            foreach ($allowedVerbs as $verb) {
                if (str_starts_with($permission, $verb)) {
                    return true;
                }
            }

            // Permission explicite sur cet accès module
            if ($access->hasPermission($permission)) {
                return true;
            }
        }

        return false;
    }

    // -------------------------------------------------------------------------
    // Companies
    // -------------------------------------------------------------------------

    public function getAuthorizedCompanies(): Collection
    {
        return $this->authorizedCompanies;
    }

    public function setAuthorizedCompanies(iterable $companies): self
    {
        $this->authorizedCompanies = new ArrayCollection();
        foreach ($companies as $company) {
            $this->addAuthorizedCompany($company);
        }
        if ($this->defaultCompany && !$this->authorizedCompanies->contains($this->defaultCompany)) {
            $this->defaultCompany = $this->authorizedCompanies->first() ?: null;
        }

        return $this;
    }

    public function addAuthorizedCompany(Company $company): self
    {
        if (!$this->authorizedCompanies->contains($company)) {
            $this->authorizedCompanies->add($company);
        }

        return $this;
    }

    public function removeAuthorizedCompany(Company $company): self
    {
        $this->authorizedCompanies->removeElement($company);

        return $this;
    }

    public function isAuthorizedForCompany(Company $company): bool
    {
        return $this->authorizedCompanies->exists(
            fn (int $k, Company $c) => $c->getId() === $company->getId()
        );
    }

    public function grantCompanyAccess(Company $company, bool $makeDefault = false): self
    {
        $this->addAuthorizedCompany($company);
        if ($makeDefault || null === $this->defaultCompany) {
            $this->defaultCompany = $company;
        }

        return $this;
    }

    public function getDefaultCompany(): ?Company
    {
        return $this->defaultCompany;
    }

    public function setDefaultCompany(?Company $company): self
    {
        $this->defaultCompany = $company;

        return $this;
    }

    #[Assert\Callback]
    public function validateDefaultCompany(ExecutionContextInterface $context): void
    {
        if ($this->defaultCompany && !$this->authorizedCompanies->contains($this->defaultCompany)) {
            $context->buildViolation('user.default_company.must_be_authorized')
                ->atPath('defaultCompany')
                ->setTranslationDomain('errors')
                ->addViolation();
        }
    }

    #[Groups(['summary'])]
    public function getCompanyCount(): int
    {
        return $this->authorizedCompanies->count();
    }

    public function getTotpSecret(): ?string
    {
        return $this->totpSecret;
    }

    public function isTwoFactorEnabled(): bool
    {
        return null !== $this->totpSecret && null !== $this->totpEnabledAt;
    }

    public function getTwoFactorEnabledAt(): ?\DateTimeImmutable
    {
        return $this->totpEnabledAt;
    }

    /** @param list<string> $recoveryHashes */
    public function enableTwoFactor(string $encryptedSecret, array $recoveryHashes): self
    {
        $this->totpSecret = $encryptedSecret;
        $this->totpEnabledAt = new \DateTimeImmutable();
        $this->totpRecoveryCodes = $recoveryHashes;

        return $this;
    }

    public function disableTwoFactor(): self
    {
        $this->totpSecret = null;
        $this->totpEnabledAt = null;
        $this->totpRecoveryCodes = null;

        return $this;
    }

    /** @return list<string> */
    public function getRecoveryCodeHashes(): array
    {
        return array_values($this->totpRecoveryCodes ?? []);
    }

    /** @param list<string> $hashes */
    public function setRecoveryCodeHashes(array $hashes): self
    {
        $this->totpRecoveryCodes = array_values($hashes);

        return $this;
    }
}
