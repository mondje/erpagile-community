<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Réglage technique de l'instance (identifiant d'installation, horloge des
 * licences). Lu et écrit en DBAL par App\Core\License\InstanceIdentity ;
 * l'entité ne sert qu'à déclarer la table au schéma.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'instance_settings')]
class InstanceSetting
{
    #[ORM\Id]
    #[ORM\Column(name: 'setting_key', length: 64)]
    private string $key;

    #[ORM\Column(name: 'setting_value', type: 'text')]
    private string $value;

    #[ORM\Column(name: 'updated_at', type: 'datetime')]
    private \DateTimeInterface $updatedAt;

    public function getKey(): string
    {
        return $this->key;
    }

    public function getValue(): string
    {
        return $this->value;
    }

    public function getUpdatedAt(): \DateTimeInterface
    {
        return $this->updatedAt;
    }
}
