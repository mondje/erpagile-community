<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Seed;

use App\Core\View\DescriptorSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Menu de l'agenda : l'écran de l'agenda partagé (ouvert à tous).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class AgendaMenuSeeder
{
    public const TREE = [
        ['code' => 'calendar', 'label' => 'Agenda', 'icon' => 'calendar', 'route' => '/agenda'],
    ];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::menus($em, 'agenda', self::TREE);
    }
}
