<?php

namespace App\Shared\Behavior;

use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;
use Gedmo\Timestampable\Traits\TimestampableEntity as BaseTimestampableEntity;
use Symfony\Component\Serializer\Annotation as Serializer;

/**
 * @author Ernest KOUASSI <ernest.kouassi@veone.net>
 */
trait TimestampableEntity
{
    use BaseTimestampableEntity;

    #[ORM\Column(name: 'created_at', type: 'datetime')]
    #[Gedmo\Timestampable(on: 'create')]
    #[Serializer\Groups(['summary', 'details'])]
    protected $createdAt;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    #[Gedmo\Timestampable(on: 'update')]
    #[Serializer\Groups(['summary', 'details'])]
    protected $updatedAt;
}
