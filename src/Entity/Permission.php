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
#[ORM\Table(name: 'permissions')]
class Permission
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\Column(type: 'string', length: 150, unique: true)]
    #[Groups(['acl'])]
    private string $name; // ex: 'view_employees', 'edit_employees'

    #[ORM\ManyToMany(targetEntity: Role::class, mappedBy: 'permissions')]
    private Collection $roles;

    #[ORM\ManyToOne(targetEntity: Module::class, inversedBy: 'permissions')]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?Module $module = null;

    public function __construct(string $name = '')
    {
        $this->roles = new ArrayCollection();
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

    public function getRoles(): Collection
    {
        return $this->roles;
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
