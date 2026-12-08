<?php

namespace App\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'user_module_access')]
class UserModuleAccess
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\ManyToOne(targetEntity: User::class, inversedBy: 'modules')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    protected User $user;

    #[ORM\ManyToOne(targetEntity: Module::class, inversedBy: 'userAccesses')]
    #[ORM\JoinColumn(name: 'module_id', nullable: false, onDelete: 'CASCADE')]
    protected Module $module;

    #[ORM\ManyToMany(targetEntity: Role::class)]
    #[ORM\JoinTable(name: 'user_module_access_roles')]
    private Collection $roles;

    #[ORM\ManyToMany(targetEntity: Permission::class)]
    #[ORM\JoinTable(name: 'user_module_access_permissions')]
    private Collection $permissions;

    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    private ?string $accessLevel = null;

    public function __construct()
    {
        $this->roles = new ArrayCollection();
        $this->permissions = new ArrayCollection();
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function setUser(?User $user): self
    {
        $this->user = $user;

        return $this;
    }

    public function getModule(): Module
    {
        return $this->module;
    }

    public function setModule(Module $module): self
    {
        $this->module = $module;

        return $this;
    }

    public function getRoles(): Collection
    {
        return $this->roles;
    }

    public function addRole(Role $role): self
    {
        if (!$this->roles->contains($role)) {
            $this->roles->add($role);
        }

        return $this;
    }

    public function removeRole(Role $role): self
    {
        $this->roles->removeElement($role);

        return $this;
    }

    public function clearRoles(): self
    {
        $this->roles->clear();

        return $this;
    }

    public function hasRole(Role $role): bool
    {
        return $this->roles->contains($role);
    }

    public function getPermissions(): Collection
    {
        return $this->permissions;
    }

    public function setPermissions(iterable $permissions): self
    {
        $this->permissions = new ArrayCollection();

        foreach ($permissions as $permission) {
            if ($permission instanceof Permission) {
                $this->permissions->add($permission);
            }
        }

        return $this;
    }

    public function getAccessLevel(): ?string
    {
        return $this->accessLevel;
    }

    public function setAccessLevel(?string $accessLevel): self
    {
        $this->accessLevel = $accessLevel;

        return $this;
    }

    public function hasAtLeastAccessLevel(string $level): bool
    {
        $order = ['NONE' => 0, 'READ' => 1, 'WRITE' => 2, 'ADMIN' => 3];

        return ($order[$this->accessLevel] ?? 0) >= ($order[$level] ?? 0);
    }

    /** Accès qui porte des droits explicites (permissions ou rôles) en plus de son niveau. */
    public function hasExplicitGrants(): bool
    {
        return !$this->permissions->isEmpty() || !$this->roles->isEmpty();
    }

    /** Permission accordée nommément, ou par un rôle attribué sur ce module. */
    public function hasPermission(string $name, bool $exact = true): bool
    {
        foreach ($this->roles as $role) {
            foreach ($role->getPermissions() as $perm) {
                if ($exact ? $perm->getName() === $name : str_starts_with($name, $perm->getName())) {
                    return true;
                }
            }
        }

        /** @var Permission $perm */
        foreach ($this->permissions as $perm) {
            if ($exact) {
                if ($perm->getName() === $name) {
                    return true;
                }
            } else {
                if (str_starts_with($name, $perm->getName())) {
                    return true;
                }
            }
        }

        return false;
    }
}
