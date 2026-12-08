<?php

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * Describes a complete view of a module (list, form, kanban...).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'module_views')]
// Ces index servent la résolution des descripteurs : le moteur interroge
// toujours (module, type de vue, ressource) et filtre sur `enabled`. Déclarés
// ici pour qu'une synchronisation du schéma ne les supprime pas.
#[ORM\Index(name: 'idx_module_views_resource', columns: ['module_id', 'view_type', 'resource'])]
#[ORM\Index(name: 'idx_module_views_enabled', columns: ['enabled'])]
class ModuleView
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: Module::class, inversedBy: 'views')]
    #[ORM\JoinColumn(nullable: false)]
    private Module $module;

    #[ORM\Column(type: 'string', length: 20)]
    #[Groups(['summary', 'details'])]
    private string $viewType;   // 'list' | 'form' | 'kanban' | 'calendar' | 'detail'

    /**
     * Segment de ressource dans l'URL frontend : /{module}/{resource}.
     * Discrimine les vues d'un même viewType au sein d'un module : un module a
     * autant de vues 'list' que de ressources ('contacts', 'quotes', 'products'…).
     * Nullable pour rester compatible avec les vues déjà en base non qualifiées.
     */
    #[ORM\Column(type: 'string', length: 100, nullable: true)]
    #[Groups(['summary', 'details'])]
    private ?string $resource = null;

    #[ORM\Column(type: 'string', length: 150)]
    #[Groups(['summary', 'details'])]
    private string $title;      // "Opportunités", "Nouvel employé"

    // Endpoint API REST de la ressource
    // ex: "/api/crm/opportunities"
    #[ORM\Column(type: 'string', length: 200)]
    #[Groups(['summary', 'details'])]
    private string $endpoint;

    // JSON : colonnes (list), sections+champs (form), config (kanban)
    #[ORM\Column(name: 'view_schema', type: 'json')]
    #[Groups(['details'])]
    private array $schema = [];

    // JSON : filtres disponibles
    #[ORM\Column(type: 'json')]
    #[Groups(['details'])]
    private array $filters = [];

    // JSON : actions disponibles (créer, exporter, supprimer en masse...)
    #[ORM\Column(type: 'json')]
    #[Groups(['details'])]
    private array $actions = [];

    // Tri par défaut : { "field": "createdAt", "direction": "desc" }
    #[ORM\Column(type: 'json', nullable: true)]
    #[Groups(['details'])]
    private ?array $defaultSort = null;

    // Permission requise pour accéder à cette vue
    #[ORM\Column(type: 'string', length: 150, nullable: true)]
    #[Groups(['acl', 'summary', 'details'])]
    private ?string $requiredPermission = null;

    #[ORM\Column(type: 'boolean', options: ['default' => true])]
    #[Groups(['summary', 'details'])]
    private bool $enabled = true;

    public function __construct()
    {
    }

    // Getters and Setters

    public function getModule(): Module
    {
        return $this->module;
    }

    public function setModule(Module $module): self
    {
        $this->module = $module;

        return $this;
    }

    public function getViewType(): string
    {
        return $this->viewType;
    }

    public function setViewType(string $viewType): self
    {
        $this->viewType = $viewType;

        return $this;
    }

    public function getResource(): ?string
    {
        return $this->resource;
    }

    public function setResource(?string $resource): self
    {
        $this->resource = $resource;

        return $this;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getEndpoint(): string
    {
        return $this->endpoint;
    }

    public function setEndpoint(string $endpoint): self
    {
        $this->endpoint = $endpoint;

        return $this;
    }

    public function getSchema(): array
    {
        return $this->schema;
    }

    public function setSchema(array $schema): self
    {
        $this->schema = $schema;

        return $this;
    }

    public function getFilters(): array
    {
        return $this->filters;
    }

    public function setFilters(array $filters): self
    {
        $this->filters = $filters;

        return $this;
    }

    public function getActions(): array
    {
        return $this->actions;
    }

    public function setActions(array $actions): self
    {
        $this->actions = $actions;

        return $this;
    }

    public function getDefaultSort(): ?array
    {
        return $this->defaultSort;
    }

    public function setDefaultSort(?array $defaultSort): self
    {
        $this->defaultSort = $defaultSort;

        return $this;
    }

    public function getRequiredPermission(): ?string
    {
        return $this->requiredPermission;
    }

    public function setRequiredPermission(?string $requiredPermission): self
    {
        $this->requiredPermission = $requiredPermission;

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
