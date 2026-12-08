<?php

declare(strict_types=1);

namespace App\Modules\Admin\Installer;

use App\Core\Module\ModuleInstallerInterface;
use App\Modules\Admin\Seed\AdminMenuSeeder;
use App\Modules\Admin\Seed\AdminViewSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Le module n'apporte ni entité ni table : les sociétés appartiennent au noyau.
 * Il n'apporte que les descripteurs qui les rendent administrables depuis
 * l'écran.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class Installer implements ModuleInstallerInterface
{
    public function install(EntityManagerInterface $em): void
    {
        (new AdminViewSeeder())->run($em);
        (new AdminMenuSeeder())->run($em);
    }

    public function uninstall(EntityManagerInterface $em): void
    {
        \App\Core\View\DescriptorSeeder::purge($em, 'admin');
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        $this->install($em);
    }
}
