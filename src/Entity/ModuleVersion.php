<?php

declare(strict_types=1);

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * @author N'guessan
 */
#[ORM\Entity]
#[ORM\Table(name: 'module_versions')]
class ModuleVersion
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: Module::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    #[Groups(['details'])]
    protected Module $module;

    #[ORM\Column(type: 'string', length: 50)]
    #[Groups(['summary', 'details'])]
    protected string $version;

    #[ORM\Column(type: 'text', nullable: true)]
    #[Groups(['details'])]
    protected ?string $changelog = null;

    #[ORM\Column(type: 'string', length: 255)]
    #[Groups(['details'])]
    protected string $downloadUrl;

    #[ORM\Column(type: 'string', length: 64)]
    #[Groups(['details'])]
    protected string $checksum;

    #[ORM\Column(type: 'json', nullable: true)]
    #[Groups(['details'])]
    protected array $dependencies;

    public function __construct()
    {
        $this->changelog = null;
        $this->dependencies = [];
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

    public function getVersion(): string
    {
        return $this->version;
    }

    public function setVersion(string $version): self
    {
        $this->version = $version;

        return $this;
    }

    public function getChangelog(): ?string
    {
        return $this->changelog;
    }

    public function setChangelog(?string $changelog): self
    {
        $this->changelog = $changelog;

        return $this;
    }

    public function getDownloadUrl(): string
    {
        return $this->downloadUrl;
    }

    public function setDownloadUrl(string $downloadUrl): self
    {
        $this->downloadUrl = $downloadUrl;

        return $this;
    }

    public function getChecksum(): string
    {
        return $this->checksum;
    }

    public function setChecksum(string $checksum): self
    {
        $this->checksum = $checksum;

        return $this;
    }

    public function getDependencies(): array
    {
        return $this->dependencies;
    }

    public function setDependencies(array $dependencies): self
    {
        $this->dependencies = $dependencies;

        return $this;
    }
}
