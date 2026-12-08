<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Installer;

use App\Core\Module\ModuleInstallerInterface;
use App\Core\View\DescriptorSeeder;
use App\Modules\Purchase\Seed\PurchaseMenuSeeder;
use App\Modules\Purchase\Seed\PurchaseViewSeeder;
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
        DescriptorSeeder::purge($em, 'purchase');
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        (new PurchaseViewSeeder())->run($em);
        (new PurchaseMenuSeeder())->run($em);
    }
}
