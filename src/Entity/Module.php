<?php

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'modules')]
class Module
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\Column(type: 'string', length: 50, unique: true)]
    #[Groups(['acl', 'summary', 'details'])]
    protected string $code;

    #[ORM\Column(type: 'string', length: 150)]
    #[Groups(['acl', 'summary', 'details'])]
    protected string $name;

    // FIX Design 1 : toutes les colonnes optionnelles sont nullable: true + type ?string
    #[ORM\Column(type: 'string', length: 250, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $description = null;

    // FIX Design 1 : price est un montant décimal, pas une string
    #[ORM\Column(type: 'decimal', precision: 10, scale: 2, nullable: true)]
    #[Groups(['details'])]
    protected ?string $price = null;

    #[ORM\Column(type: 'string', length: 3, nullable: true)]
    #[Groups(['details'])]
    protected ?string $currency = null;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    #[Groups(['summary', 'details'])]
    protected bool $premium = false;

    #[ORM\Column(type: 'string', length: 250, nullable: true)]
    #[Groups(['details'])]
    protected ?string $authorLogo = null;

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $icon = null;

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $route = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    #[Groups(['summary', 'details'])]
    protected bool $enabled = true;

    /**
     * Version actuellement installée sur cette instance.
     * Les versions disponibles sur la Marketplace sont dans ModuleVersion.
     */
    #[ORM\Column(type: 'string', length: 20, options: ['default' => '1.0.0'])]
    #[Groups(['summary', 'details'])]
    protected string $version = '1.0.0';

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    #[Groups(['summary', 'details'])]
    protected bool $installed = false;

    #[ORM\Column(type: 'boolean', options: ['default' => false])]
    #[Groups(['details'])]
    protected bool $isCore = false;

    #[ORM\Column(type: 'json', nullable: true)]
    protected array $dependencies = [];

    #[ORM\OneToMany(targetEntity: Role::class, mappedBy: 'module', cascade: ['persist'])]
    protected Collection $roles;

    #[ORM\OneToMany(targetEntity: Permission::class, mappedBy: 'module', cascade: ['persist'])]
    protected Collection $permissions;

    /** @var Collection<int, UserModuleAccess> */
    #[ORM\OneToMany(targetEntity: UserModuleAccess::class, mappedBy: 'module', cascade: ['persist'], orphanRemoval: true)]
    protected Collection $userAccesses;

    /** @var Collection<int, ModuleView> */
    #[ORM\OneToMany(targetEntity: ModuleView::class, mappedBy: 'module', cascade: ['persist'], orphanRemoval: true)]
    protected Collection $views;

    /** @var Collection<int, ModuleApp> */
    #[ORM\OneToMany(targetEntity: ModuleApp::class, mappedBy: 'module', cascade: ['persist'], orphanRemoval: true)]
    protected Collection $apps;

    public function __construct(string $code = '', string $name = '')
    {
        $this->code = $code;
        $this->name = $name;
        $this->roles = new ArrayCollection();
        $this->permissions = new ArrayCollection();
        $this->userAccesses = new ArrayCollection();
        $this->views = new ArrayCollection();
        $this->apps = new ArrayCollection();
    }

    // -------------------------------------------------------------------------
    // UserAccesses
    // -------------------------------------------------------------------------

    /** @return Collection<int, UserModuleAccess> */
    public function getUserAccesses(): Collection
    {
        return $this->userAccesses;
    }

    public function addUserAccess(UserModuleAccess $userModuleAccess): self
    {
        if (!$this->userAccesses->contains($userModuleAccess)) {
            $this->userAccesses->add($userModuleAccess);
            if ($userModuleAccess->getModule() !== $this) {
                $userModuleAccess->setModule($this);
            }
        }

        return $this;
    }

    public function removeUserAccess(UserModuleAccess $userModuleAccess): self
    {
        $this->userAccesses->removeElement($userModuleAccess);

        return $this;
    }

    // -------------------------------------------------------------------------
    // Roles & Permissions
    // -------------------------------------------------------------------------

    /** @return Collection<int, Role> */
    public function getRoles(): Collection
    {
        return $this->roles;
    }

    public function addRole(Role $role): self
    {
        if (!$this->roles->contains($role)) {
            $this->roles->add($role);
            $role->setModule($this);
        }

        return $this;
    }

    /** @return Collection<int, Permission> */
    public function getPermissions(): Collection
    {
        return $this->permissions;
    }

    public function addPermission(Permission $permission): self
    {
        if (!$this->permissions->contains($permission)) {
            $this->permissions->add($permission);
            $permission->setModule($this);
        }

        return $this;
    }

    // -------------------------------------------------------------------------
    // Views
    // -------------------------------------------------------------------------

    /** @return Collection<int, ModuleView> */
    public function getViews(): Collection
    {
        return $this->views;
    }

    public function addView(ModuleView $view): self
    {
        if (!$this->views->contains($view)) {
            $this->views->add($view);
            if ($view->getModule() !== $this) {
                $view->setModule($this);
            }
        }

        return $this;
    }

    public function removeView(ModuleView $view): self
    {
        $this->views->removeElement($view);

        return $this;
    }

    // -------------------------------------------------------------------------
    // Apps
    // -------------------------------------------------------------------------

    /** @return Collection<int, ModuleApp> */
    public function getApps(): Collection
    {
        return $this->apps;
    }

    public function addApp(ModuleApp $app): self
    {
        if (!$this->apps->contains($app)) {
            $this->apps->add($app);
            if ($app->getModule() !== $this) {
                $app->setModule($this);
            }
        }

        return $this;
    }

    public function removeApp(ModuleApp $app): self
    {
        $this->apps->removeElement($app);

        return $this;
    }

    // -------------------------------------------------------------------------
    // Scalaires
    // -------------------------------------------------------------------------

    public function getCode(): string
    {
        return $this->code;
    }

    public function setCode(string $code): self
    {
        $this->code = $code;

        return $this;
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

    public function getPrice(): ?string
    {
        return $this->price;
    }

    /**
     * Accepte float|int|string|null — normalise en string pour Doctrine DECIMAL.
     */
    public function setPrice(float|int|string|null $price): self
    {
        $this->price = null !== $price ? (string) $price : null;

        return $this;
    }

    public function getCurrency(): ?string
    {
        return $this->currency;
    }

    public function setCurrency(?string $currency): self
    {
        $this->currency = $currency ? strtoupper($currency) : null;

        return $this;
    }

    public function isPremium(): bool
    {
        return $this->premium;
    }

    public function setPremium(bool $premium): self
    {
        $this->premium = $premium;

        return $this;
    }

    public function getAuthorLogo(): ?string
    {
        return $this->authorLogo;
    }

    public function setAuthorLogo(?string $authorLogo): self
    {
        $this->authorLogo = $authorLogo;

        return $this;
    }

    public function getIcon(): ?string
    {
        return $this->icon;
    }

    public function setIcon(?string $icon): self
    {
        $this->icon = $icon;

        return $this;
    }

    public function getRoute(): ?string
    {
        return $this->route;
    }

    public function setRoute(?string $route): self
    {
        $this->route = $route;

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

    public function getVersion(): string
    {
        return $this->version;
    }

    public function setVersion(string $version): self
    {
        $this->version = $version;

        return $this;
    }

    public function isInstalled(): bool
    {
        return $this->installed;
    }

    public function setInstalled(bool $installed): self
    {
        $this->installed = $installed;

        return $this;
    }

    public function isCore(): bool
    {
        return $this->isCore;
    }

    public function setCore(bool $core): self
    {
        $this->isCore = $core;

        return $this;
    }

    public function getDependencies(): array
    {
        return $this->dependencies ?? [];
    }

    public function setDependencies(array $dependencies): self
    {
        $this->dependencies = $dependencies;

        return $this;
    }
}
