<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\MenuRepository;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use App\Shared\Enum\MenuType;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * Nœud de l'arbre de navigation d'un module — équivalent de ir.ui.menu sous Odoo.
 *
 * Un Menu appartient toujours à un Module, peut avoir un parent (pour les
 * dropdowns et sections de sidebar) et porte ses propres règles d'accès
 * (permission et/ou niveau d'accès minimum requis).
 *
 * Le frontend ne reçoit JAMAIS un menu auquel l'utilisateur n'a pas droit —
 * le filtrage se fait côté backend, dans MenuController::tree().
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity(repositoryClass: MenuRepository::class)]
#[ORM\Table(name: 'menus')]
#[ORM\Index(name: 'idx_menu_module_position', columns: ['module_id', 'position'])]
class Menu
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\Column(type: 'string', length: 150, unique: true)]
    #[Assert\NotBlank(message: 'menu.code.required')]
    #[Groups(['summary', 'details'])]
    private string $code;

    #[ORM\Column(type: 'string', length: 150)]
    #[Assert\NotBlank(message: 'menu.label.required')]
    #[Groups(['summary', 'details'])]
    private string $label;

    #[ORM\Column(type: 'string', length: 60, nullable: true)]
    #[Groups(['summary', 'details'])]
    private ?string $icon = null;

    #[ORM\Column(type: 'string', length: 200, nullable: true)]
    #[Groups(['summary', 'details'])]
    private ?string $route = null;

    #[ORM\Column(type: 'string', length: 20, enumType: MenuType::class)]
    #[Groups(['summary', 'details'])]
    private MenuType $type;

    #[ORM\Column(type: 'integer', options: ['default' => 0])]
    #[Groups(['summary', 'details'])]
    private int $position = 0;

    #[ORM\ManyToOne(targetEntity: Module::class)]
    #[ORM\JoinColumn(name: 'module_id', nullable: false, onDelete: 'CASCADE')]
    #[Groups(['details'])]
    private Module $module;

    #[ORM\ManyToOne(targetEntity: self::class, inversedBy: 'children')]
    #[ORM\JoinColumn(name: 'parent_id', nullable: true, onDelete: 'CASCADE')]
    private ?self $parent = null;

    /** @var Collection<int, Menu> */
    #[ORM\OneToMany(targetEntity: self::class, mappedBy: 'parent', cascade: ['persist'], orphanRemoval: true)]
    #[ORM\OrderBy(['position' => 'ASC'])]
    #[Groups(['details'])]
    private Collection $children;

    #[ORM\Column(type: 'string', length: 150, nullable: true)]
    #[Groups(['details'])]
    private ?string $requiredPermission = null;

    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    #[Groups(['details'])]
    private ?string $requiredAccessLevel = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    #[Groups(['summary', 'details'])]
    private bool $enabled = true;

    public function __construct(string $code = '', string $label = '', MenuType $type = MenuType::TOP_LEVEL)
    {
        $this->code = $code;
        $this->label = $label;
        $this->type = $type;
        $this->children = new ArrayCollection();
    }

    // -------------------------------------------------------------------------
    // Getters / Setters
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

    public function getLabel(): string
    {
        return $this->label;
    }

    public function setLabel(string $label): self
    {
        $this->label = $label;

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

    public function getType(): MenuType
    {
        return $this->type;
    }

    public function setType(MenuType $type): self
    {
        $this->type = $type;

        return $this;
    }

    public function getPosition(): int
    {
        return $this->position;
    }

    public function setPosition(int $position): self
    {
        $this->position = $position;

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

    public function getParent(): ?self
    {
        return $this->parent;
    }

    public function setParent(?self $parent): self
    {
        $this->parent = $parent;

        return $this;
    }

    /** @return Collection<int, Menu> */
    public function getChildren(): Collection
    {
        return $this->children;
    }

    public function addChild(self $child): self
    {
        if (!$this->children->contains($child)) {
            $this->children->add($child);
            $child->setParent($this);
        }

        return $this;
    }

    public function removeChild(self $child): self
    {
        if ($this->children->removeElement($child) && $child->getParent() === $this) {
            $child->setParent(null);
        }

        return $this;
    }

    public function getRequiredPermission(): ?string
    {
        return $this->requiredPermission;
    }

    public function setRequiredPermission(?string $permission): self
    {
        $this->requiredPermission = $permission;

        return $this;
    }

    public function getRequiredAccessLevel(): ?string
    {
        return $this->requiredAccessLevel;
    }

    public function setRequiredAccessLevel(?string $level): self
    {
        $this->requiredAccessLevel = $level;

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
}
