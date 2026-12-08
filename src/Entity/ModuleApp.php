<?php

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'module_apps')]
// Déclaré en attribut distinct : la propriété `uniqueConstraints` de ORM\Table
// n'a aucun effet et disparaît en ORM 4. Elle laissait l'index absent du schéma
// attendu — donc supprimé à chaque synchronisation — et émettait une
// dépréciation à chaque chargement des métadonnées.
#[ORM\UniqueConstraint(name: 'uniq_module_app_code', columns: ['module_id', 'code'])]
class ModuleApp
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\Column(type: 'string', length: 50)]
    #[Groups(['summary', 'details'])]
    protected string $code;

    #[ORM\Column(type: 'string', length: 150)]
    #[Groups(['summary', 'details'])]
    protected string $label;

    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $icon = null;

    #[ORM\Column(type: 'string', length: 250, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $route = null;

    /**
     * Couleur de la tuile dans le lanceur (#RRGGBB). Déclarée par le manifeste du
     * module : le frontend ne connaît aucun module et ne peut donc pas l'inventer.
     */
    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $color = null;

    /** Phrase courte affichée au survol de la tuile et dans la recherche. */
    #[ORM\Column(type: 'string', length: 255, nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?string $description = null;

    #[ORM\Column(type: 'integer', nullable: true)]
    #[Groups(['summary', 'details'])]
    protected ?int $position = null;

    #[ORM\Column(type: 'string', length: 150, nullable: true)]
    #[Groups(['details'])]
    protected ?string $requiredPermission = null;

    #[ORM\Column(type: 'string', length: 20, nullable: true)]
    #[Groups(['details'])]
    protected ?string $requiredAccessLevel = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    #[Groups(['summary', 'details'])]
    protected bool $enabled = true;

    #[ORM\ManyToOne(targetEntity: Module::class, inversedBy: 'apps')]
    #[ORM\JoinColumn(nullable: false)]
    protected Module $module;

    public function __construct(string $code = '', string $label = '')
    {
        $this->code = $code;
        $this->label = $label;
    }

    // -------------------------------------------------------------------------
    // Getters & Setters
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

    public function getColor(): ?string
    {
        return $this->color;
    }

    public function setColor(?string $color): self
    {
        $this->color = $color;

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

    public function getPosition(): ?int
    {
        return $this->position;
    }

    public function setPosition(?int $position): self
    {
        $this->position = $position;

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

    public function getModule(): Module
    {
        return $this->module;
    }

    public function setModule(Module $module): self
    {
        $this->module = $module;

        return $this;
    }
}
