<?php

namespace App\Command;

use App\Core\Module\ModuleDiscovery;
use App\Core\Module\ModuleManager;
use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(
    name: 'erpagile:modules:sync',
    description: 'Synchronize modules from filesystem to database'
)]
class SyncModulesCommand extends Command
{
    public function __construct(
        private readonly ModuleDiscovery $moduleDiscovery,
        private readonly EntityManagerInterface $em,
        private readonly string $modulesPath,
        private readonly ModuleManager $moduleManager,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $before = count($this->em->getRepository(Module::class)->findAll());

        $output->writeln('<info>Synchronizing modules...</info>');

        $this->moduleDiscovery->sync(em: $this->em, modulesPath: $this->modulesPath);

        $after = count($this->em->getRepository(Module::class)->findAll());

        $output->writeln(sprintf(
            '<info>Modules synchronized: %d → %d</info>',
            $before,
            $after
        ));

        // Aligne aussi les apps du lanceur : un module déjà installé dont le manifeste
        // gagne des apps ne les verrait pas créées par le seul cycle install/update.
        $apps = 0;
        foreach ($this->em->getRepository(Module::class)->findBy(['installed' => true]) as $module) {
            $this->moduleManager->syncApps($module);
            $apps += $module->getApps()->count();
        }

        $output->writeln(sprintf('<info>Launcher apps synchronized: %d</info>', $apps));

        $output->writeln(messages: '<info>Modules synchronized successfully.</info>');

        return Command::SUCCESS;
    }
}
