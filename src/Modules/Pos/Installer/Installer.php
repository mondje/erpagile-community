<?php

declare(strict_types=1);

namespace App\Modules\Pos\Installer;

use App\Core\Localization\Localization;
use App\Core\Module\ModuleInstallerInterface;
use App\Core\View\DescriptorSeeder;
use App\Entity\Company;
use App\Modules\Pos\Domain\Entity\CashRegister;
use App\Modules\Pos\Seed\PosMenuSeeder;
use App\Modules\Pos\Seed\PosViewSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class Installer implements ModuleInstallerInterface
{
    /** Nom de la caisse créée pour chaque société, dans la langue de ses données. */
    private const MAIN_REGISTER = ['fr' => 'Caisse principale', 'en' => 'Main register'];

    public function install(EntityManagerInterface $em): void
    {
        $this->upgrade($em, '', '');
    }

    public function uninstall(EntityManagerInterface $em): void
    {
        DescriptorSeeder::purge($em, 'pos');
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        (new PosViewSeeder())->run($em);
        (new PosMenuSeeder())->run($em);

        foreach ($em->getRepository(Company::class)->findAll() as $company) {
            $this->provisionCompany($em, $company);
        }
        $em->flush();
    }

    /** Une caisse principale par société, pour encaisser dès l'installation. */
    public function provisionCompany(EntityManagerInterface $em, Company $company): void
    {
        if ($em->getRepository(CashRegister::class)->findOneBy(['company' => $company])) {
            return;
        }
        $register = (new CashRegister())
            ->setName(self::MAIN_REGISTER[Localization::language($company)] ?? self::MAIN_REGISTER['en'])
            ->setCode('MAIN');
        $register->setCompany($company);
        $em->persist($register);
    }
}
