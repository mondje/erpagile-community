<?php

declare(strict_types=1);

namespace App\Modules\Project\Installer;

use App\Core\Module\ModuleInstallerInterface;
use App\Core\View\DescriptorSeeder;
use App\Modules\Project\Seed\ProjectMenuSeeder;
use App\Modules\Project\Seed\ProjectViewSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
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
        DescriptorSeeder::purge($em, 'project');
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        (new ProjectViewSeeder())->run($em);
        (new ProjectMenuSeeder())->run($em);
    }
}
