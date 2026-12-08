<?php

declare(strict_types=1);

namespace App\Modules\HR\Installer;

use App\Core\Module\ModuleInstallerInterface;
use App\Core\View\DescriptorSeeder;
use App\Entity\Company;
use App\Modules\HR\Application\EmployeePhotos;
use App\Modules\HR\Domain\Entity\LeaveType;
use App\Modules\HR\Seed\HRMenuSeeder;
use App\Modules\HR\Seed\HRViewSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class Installer implements ModuleInstallerInterface
{
    /** Types d'absence proposés à l'installation, pour chaque société. */
    private const LEAVE_TYPES = [
        ['code' => 'CP', 'name' => 'Congés payés', 'color' => '#10B981', 'paid' => true, 'balance' => true, 'approval' => true],
        ['code' => 'MAL', 'name' => 'Maladie', 'color' => '#EF4444', 'paid' => true, 'balance' => false, 'approval' => true],
        ['code' => 'SS', 'name' => 'Sans solde', 'color' => '#64748B', 'paid' => false, 'balance' => false, 'approval' => true],
        ['code' => 'MAT', 'name' => 'Maternité', 'color' => '#EC4899', 'paid' => true, 'balance' => false, 'approval' => true],
        ['code' => 'PAT', 'name' => 'Paternité', 'color' => '#3B82F6', 'paid' => true, 'balance' => false, 'approval' => true],
        ['code' => 'EVT', 'name' => 'Événement familial', 'color' => '#8B5CF6', 'paid' => true, 'balance' => false, 'approval' => true],
        ['code' => 'REC', 'name' => 'Récupération', 'color' => '#F59E0B', 'paid' => true, 'balance' => false, 'approval' => false],
    ];

    public function install(EntityManagerInterface $em): void
    {
        (new HRViewSeeder())->run($em);
        (new HRMenuSeeder())->run($em);
        self::seedReferenceData($em);
    }

    public function uninstall(EntityManagerInterface $em): void
    {
        DescriptorSeeder::purge($em, 'hr');
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        // Les descripteurs s'écrivent par clé naturelle : les rejouer aligne la
        // base sur le code sans dupliquer.
        (new HRViewSeeder())->run($em);
        (new HRMenuSeeder())->run($em);
        self::seedReferenceData($em);
        // Photos des fiches reportées sur les comptes reliés (HR 2.2.2).
        EmployeePhotos::syncAll($em);
    }

    public static function seedReferenceData(EntityManagerInterface $em): void
    {
        foreach ($em->getRepository(Company::class)->findAll() as $company) {
            (new self())->provisionCompany($em, $company);
        }

        $em->flush();
    }

    /** Données de référence d'une société : appelé à l'installation et à la création d'une société. */
    public function provisionCompany(EntityManagerInterface $em, Company $company): void
    {
        $repository = $em->getRepository(LeaveType::class);

        foreach (self::LEAVE_TYPES as $definition) {
            if ($repository->findOneBy(['company' => $company, 'code' => $definition['code']])) {
                continue;
            }

            $type = (new LeaveType())
                ->setCode($definition['code'])
                ->setName($definition['name'])
                ->setColor($definition['color'])
                ->setPaid($definition['paid'])
                ->setDeductsFromBalance($definition['balance'])
                ->setRequiresApproval($definition['approval']);
            $type->setCompany($company);
            $em->persist($type);
        }
    }
}
