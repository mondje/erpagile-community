<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\License\InstanceIdentity;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Identifiant de cette instance : le client le communique pour recevoir sa licence.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:instance:id', description: 'Affiche l\'identifiant unique de cette installation (pour la licence)')]
final class InstanceIdCommand extends Command
{
    public function __construct(private readonly InstanceIdentity $instance)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln($this->instance->id());

        return Command::SUCCESS;
    }
}
