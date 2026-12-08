<?php

namespace App\Shared\Behavior;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Serializer\Annotation\Groups;

/**
 * @author Ernest KOUASSI <ernest.kouassi@veone.net>
 */
trait Labelable
{
    #[ORM\Column(type: 'string', nullable: true)]
    #[Groups(['acl'])]
    private ?string $label = null;

    public function getLabel(): ?string
    {
        return $this->label;
    }

    public function setLabel(?string $label): self
    {
        $this->label = $label;

        return $this;
    }
}
