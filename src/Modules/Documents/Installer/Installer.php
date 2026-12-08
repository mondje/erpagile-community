<?php

declare(strict_types=1);

namespace App\Modules\Documents\Installer;

use App\Core\Localization\Localization;
use App\Core\Module\ModuleInstallerInterface;
use App\Core\View\DescriptorSeeder;
use App\Entity\Company;
use App\Modules\Documents\Domain\Entity\Folder;
use App\Modules\Documents\Seed\DocumentsMenuSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Installation des documents : menu, et les dossiers de départ de chaque
 * société (dans sa langue).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class Installer implements ModuleInstallerInterface
{
    /** Dossiers de départ : clé => nom par langue. */
    public const FOLDERS = [
        'general' => ['fr' => 'Général', 'en' => 'General'],
        'contracts' => ['fr' => 'Contrats', 'en' => 'Contracts'],
        'purchases' => ['fr' => 'Factures fournisseurs', 'en' => 'Supplier invoices'],
        'hr' => ['fr' => 'Ressources humaines', 'en' => 'Human resources'],
        'admin' => ['fr' => 'Administratif et juridique', 'en' => 'Administration and legal'],
    ];

    public function install(EntityManagerInterface $em): void
    {
        $this->upgrade($em, '', '');
    }

    public function uninstall(EntityManagerInterface $em): void
    {
        DescriptorSeeder::purge($em, 'documents');
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        (new DocumentsMenuSeeder())->run($em);
        foreach ($em->getRepository(Company::class)->findAll() as $company) {
            $this->provisionCompany($em, $company);
        }
        $em->flush();
    }

    public function provisionCompany(EntityManagerInterface $em, Company $company): void
    {
        if (null !== $em->getRepository(Folder::class)->findOneBy(['company' => $company])) {
            return;
        }
        $language = Localization::language($company);
        foreach (self::FOLDERS as $key => $names) {
            $folder = (new Folder())->setName($names[$language] ?? $names['en'])->setSystemKey($key);
            $folder->setCompany($company);
            $em->persist($folder);
        }
    }
}
