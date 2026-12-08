<?php

namespace App\Entity;

use App\Shared\Behavior\BelongsToCompany;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation as Serializer;
use Symfony\Component\Validator\Constraints as Assert;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'logs')]
class Log
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;
    use BelongsToCompany;

    #[ORM\Column(name: 'action', type: Types::STRING, length: 255, nullable: false)]
    #[Serializer\Groups(['summary', 'details'])]
    #[Assert\NotNull]
    protected string $action;

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    #[Serializer\Groups(['details'])]
    protected ?string $description = null;

    #[ORM\Column(name: 'ip_address', type: Types::STRING, length: 45, nullable: true)]
    #[Serializer\Groups(['details'])]
    protected ?string $ipAddress = null;

    // Getters et setters...

    public function getAction(): string
    {
        return $this->action;
    }

    public function setAction(string $action): self
    {
        $this->action = $action;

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

    public function getIpAddress(): ?string
    {
        return $this->ipAddress;
    }

    public function setIpAddress(?string $ipAddress): self
    {
        $this->ipAddress = $ipAddress;

        return $this;
    }
}
