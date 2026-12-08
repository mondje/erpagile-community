<?php

namespace App\Command;

use App\Core\Module\ModuleInstaller;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(
    name: 'erpagile:module:uninstall',
    description: 'Uninstall a module'
)]
class UninstallModuleCommand extends Command
{
    public function __construct(
        private readonly ModuleInstaller $installer,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(name: 'code', mode: InputArgument::REQUIRED, description: 'Module code');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $code = strtolower(string: $input->getArgument(name: 'code'));

        try {
            $this->installer->uninstall(code: $code);

            $output->writeln(messages: '<info>Module uninstalled successfully</info>');

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $output->writeln(messages: '<error>'.$e->getMessage().'</error>');

            return Command::FAILURE;
        }
    }
}
