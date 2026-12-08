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
#[ORM\Table(name: 'roles')]
class Role
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\Column(type: 'string', length: 100, unique: true)]
    #[Groups(['acl'])]
    private string $name; // ex: 'ADMIN_RH' or 'user_rh'

    #[ORM\ManyToMany(targetEntity: Permission::class, inversedBy: 'roles')]
    #[ORM\JoinTable(name: 'role_permissions')]
    private Collection $permissions;

    #[ORM\ManyToOne(targetEntity: Module::class, inversedBy: 'roles')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Module $module = null;

    public function __construct(string $name = '')
    {
        $this->permissions = new ArrayCollection();
        $this->name = $name;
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

    public function getPermissions(): Collection
    {
        return $this->permissions;
    }

    public function addPermission(Permission $p): self
    {
        if (!$this->permissions->contains($p)) {
            $this->permissions->add($p);
        }

        return $this;
    }

    public function removePermission(Permission $p): self
    {
        $this->permissions->removeElement($p);

        return $this;
    }

    public function getModule(): ?Module
    {
        return $this->module;
    }

    public function setModule(?Module $module): self
    {
        $this->module = $module;

        return $this;
    }
}
