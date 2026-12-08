<?php

namespace App\Modules\CRM\Installer;

use App\Core\Module\MigrationRunner;
use App\Core\Module\ModuleInstallerInterface;
use App\Modules\CRM\DataFixtures\CRMSeeder;
use App\Modules\CRM\Seed\CRMMenuSeeder;
use App\Modules\CRM\Seed\CRMViewSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class Installer implements ModuleInstallerInterface
{
    public function install(EntityManagerInterface $em): void
    {
        // Exécuter les migrations du module
        $migrationRunner = new MigrationRunner($em);
        $modulePath = $em->getRepository(\App\Entity\Module::class)->findOneBy(['code' => 'crm'])
            ? \dirname(__DIR__, 2)  // src/Modules/CRM
            : '';
        if ($modulePath) {
            $migrationRunner->run('crm', $modulePath);
        }

        // Exécuter les seeders dans l'ordre spécifié
        $menuSeeder = new CRMMenuSeeder();
        $menuSeeder->run($em);

        $viewSeeder = new CRMViewSeeder();
        $viewSeeder->run($em);

        $dataSeeder = new CRMSeeder();
        $dataSeeder->run($em);
    }

    public function uninstall(EntityManagerInterface $em): void
    {
        // Rollback les migrations du module
        $migrationRunner = new MigrationRunner($em);
        $modulePath = $em->getRepository(\App\Entity\Module::class)->findOneBy(['code' => 'crm'])
            ? \dirname(__DIR__, 2)  // src/Modules/CRM
            : '';
        if ($modulePath) {
            $migrationRunner->rollback('crm', $modulePath, '0'); // Rollback to version 0 (all migrations)
        }
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        // Écrans et menus rejoués à chaque version : les descripteurs s'écrivent
        // par clé naturelle, sans doublon.
        (new CRMMenuSeeder())->run($em);
        (new CRMViewSeeder())->run($em);
        foreach ($em->getRepository(\App\Entity\Company::class)->findAll() as $company) {
            $this->provisionCompany($em, $company);
        }
    }

    /**
     * Données de référence d'une société : types d'activité de départ. Sans eux,
     * le champ « Type » (obligatoire) des activités n'offrait aucun choix dans une
     * société créée après l'installation : aucune activité ne pouvait être créée.
     */
    public function provisionCompany(EntityManagerInterface $em, \App\Entity\Company $company): void
    {
        (new CRMSeeder())->seedActivityTypes($em, $company);
    }
}
