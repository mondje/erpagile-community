<?php

namespace App\Command;

use App\Core\Module\ModuleManager;
use App\Core\Module\VersionComparator;
use App\Entity\Module;
use App\Entity\ModuleVersion;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(
    name: 'erpagile:modules:update',
    description: 'Update all installed modules'
)]
class UpdateModulesCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ModuleManager $manager,
        private readonly VersionComparator $versionComparator,
    ) {
        parent::__construct();
    }

    /**
     * @throws \Throwable
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $modules = $this->em->getRepository(Module::class)->findAll();

        foreach ($modules as $module) {
            if (!$module->isInstalled()) {
                continue;
            }

            // Get all available versions for this module from the marketplace
            $availableVersions = $this->em->getRepository(ModuleVersion::class)
                ->findBy(['module' => $module]);

            if (empty($availableVersions)) {
                // No available versions found (maybe the module is not in the marketplace)
                continue;
            }

            // Find the latest version using version_compare
            $latestVersion = $availableVersions[0];
            foreach ($availableVersions as $version) {
                if ($this->versionComparator->isUpgrade($latestVersion->getVersion(), $version->getVersion())) {
                    $latestVersion = $version;
                }
            }

            $installedVersion = $module->getVersion();
            $availableVersion = $latestVersion->getVersion();

            if ($this->versionComparator->isUpgrade($installedVersion, $availableVersion)) {
                $this->manager->update($module, $availableVersion);
            }
        }

        $output->writeln('<info>Modules updated successfully</info>');

        return Command::SUCCESS;
    }
}
