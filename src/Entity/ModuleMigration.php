<?php

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'module_migrations')]
class ModuleMigration
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\Column(length: 50)]
    protected string $moduleCode;

    #[ORM\Column(length: 100)]
    protected string $version;

    public function __construct(string $moduleCode, string $version)
    {
        $this->moduleCode = $moduleCode;
        $this->version = $version;
    }

    public function getModuleCode(): string
    {
        return $this->moduleCode;
    }

    public function getVersion(): string
    {
        return $this->version;
    }
}
