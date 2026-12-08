<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Installer;

use App\Core\Module\ModuleInstallerInterface;
use App\Core\View\DescriptorSeeder;
use App\Modules\Agenda\Seed\AgendaMenuSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Installation de l'agenda : son menu (les tables viennent des migrations).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class Installer implements ModuleInstallerInterface
{
    public function install(EntityManagerInterface $em): void
    {
        $this->upgrade($em, '', '');
    }

    public function uninstall(EntityManagerInterface $em): void
    {
        DescriptorSeeder::purge($em, 'agenda');
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        (new AgendaMenuSeeder())->run($em);
        $em->flush();
    }
}
