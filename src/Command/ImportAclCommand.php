<?php

namespace App\Command;

use App\Service\AclInstaller;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(
    name: 'da-manager:import-acl',
    description: 'Import modules, roles and permissions (ACL)'
)]
class ImportAclCommand extends Command
{
    public function __construct(
        private AclInstaller $aclInstaller,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->aclInstaller->install();

        $output->writeln(messages: '<info>ACL installed successfully.</info>');

        return Command::SUCCESS;
    }
}
