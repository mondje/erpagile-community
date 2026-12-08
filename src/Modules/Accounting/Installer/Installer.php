<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Installer;

use App\Core\Module\ModuleInstallerInterface;
use App\Core\View\DescriptorSeeder;
use App\Entity\Company;
use App\Modules\Accounting\Application\ChartOfAccounts;
use App\Modules\Accounting\Application\FiscalYears;
use App\Modules\Accounting\Application\Reconciler;
use App\Modules\Accounting\Seed\AccountingMenuSeeder;
use App\Modules\Accounting\Seed\AccountingViewSeeder;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Installe la comptabilité et dote chaque société du plan comptable, des
 * journaux et des taxes de son pack pays (localization/{pays}/country.php et
 * le référentiel comptable qu'il désigne).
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
        DescriptorSeeder::extendActionGroup($em, 'crm', 'sales-orders', 'accounting.invoice', null);
        DescriptorSeeder::purge($em, 'accounting');
    }

    public function upgrade(EntityManagerInterface $em, string $fromVersion, string $toVersion): void
    {
        (new AccountingViewSeeder())->run($em);
        (new AccountingMenuSeeder())->run($em);

        foreach ($em->getRepository(Company::class)->findAll() as $company) {
            $this->provisionCompany($em, $company);
        }
        $em->flush();
    }

    /**
     * Plan comptable, journaux et taxes du pack pays de la société, et son
     * exercice en cours.
     * Idempotent : ne crée que ce qui manque, sans toucher aux comptes modifiés par l'utilisateur.
     */
    public function provisionCompany(EntityManagerInterface $em, Company $company): void
    {
        ChartOfAccounts::provision($em, $company);
        FiscalYears::ensure($em, $company);
        // Factures réglées avant l'arrivée du lettrage.
        Reconciler::backfill($em, $company);
        // Certification électronique des factures, si le pays la prévoit : réglages à compléter (désactivée).
        $pack = \App\Core\Localization\Localization::einvoice($company);
        if (null !== $pack && null === $em->getRepository(\App\Modules\Accounting\Domain\Entity\EInvoiceSettings::class)->findOneBy(['company' => $company])) {
            $settings = (new \App\Modules\Accounting\Domain\Entity\EInvoiceSettings())->setProvider((string) $pack['provider'])->setApiUrl($pack['testUrl'] ?? null);
            $settings->setCompany($company);
            $em->persist($settings);
        }
    }
}
