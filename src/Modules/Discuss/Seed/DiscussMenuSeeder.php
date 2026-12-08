<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Seed;

use App\Core\View\DescriptorSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Menu de la discussion : l'écran des conversations (ouvert à tous).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class DiscussMenuSeeder
{
    public const TREE = [
        ['code' => 'inbox', 'label' => 'Discussion', 'icon' => 'message', 'route' => '/discuss'],
    ];

    public function run(EntityManagerInterface $em): void
    {
        DescriptorSeeder::menus($em, 'discuss', self::TREE);
    }
}
