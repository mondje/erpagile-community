<?php

namespace App\Shared\Behavior;

use Doctrine\ORM\Mapping as ORM;
use Ramsey\Uuid\Doctrine\UuidBinaryOrderedTimeType;
use Symfony\Component\Serializer\Annotation as Serializer;

/**
 * @author Ernest KOUASSI <ernest.kouassi@veone.net>
 */
trait IdentifiableOld
{
    #[ORM\Id]
    #[ORM\Column(type: UuidBinaryOrderedTimeType::NAME, unique: true)]
    #[ORM\GeneratedValue(strategy: 'CUSTOM')]
    #[ORM\CustomIdGenerator(class: 'Ramsey\Uuid\Doctrine\UuidOrderedTimeGenerator')]
    #[Serializer\Groups(['summary', 'details'])]
    protected \Ramsey\Uuid\UuidInterface $id;

    public function getId(): string
    {
        return (string) $this->id;
    }
}
