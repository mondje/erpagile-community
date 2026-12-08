<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Installer;

use App\Core\Module\ModuleInstallerInterface;
use App\Core\View\DescriptorSeeder;
use App\Entity\Company;
use App\Modules\Inventory\Domain\Entity\Warehouse;
use App\Modules\Inventory\Seed\InventoryMenuSeeder;
use App\Modules\Inventory\Seed\InventoryViewSeeder;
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
        DescriptorSeeder::extendActionGroup($em, 'crm', 'sales-orders', 'inventory.ship', null);
        DescriptorSeeder::purge($em, 'inventory');
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        (new InventoryViewSeeder())->run($em);
        (new InventoryMenuSeeder())->run($em);

        foreach ($em->getRepository(Company::class)->findAll() as $company) {
            $this->provisionCompany($em, $company);
        }
        $em->flush();
    }

    /** Un entrepôt principal par société, pour que réceptions et livraisons aient une cible. */
    public function provisionCompany(EntityManagerInterface $em, Company $company): void
    {
        if ($em->getRepository(Warehouse::class)->findOneBy(['company' => $company])) {
            return;
        }

        $warehouse = (new Warehouse())->setName('Entrepôt principal')->setCode('WH')->setIsDefault(true);
        $warehouse->setCompany($company);
        $em->persist($warehouse);
    }
}
