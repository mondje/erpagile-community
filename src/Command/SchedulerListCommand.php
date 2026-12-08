<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\Schedule\Scheduler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Liste des tâches automatiques : état, fréquence, prochaine et dernière
 * exécution, signe de vie du planificateur.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:scheduler:list', description: 'Liste les tâches automatiques et leur état')]
final class SchedulerListCommand extends Command
{
    public function __construct(private readonly Scheduler $scheduler)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $rows = [];
        foreach ($this->scheduler->states() as $name => $state) {
            $rows[] = [$name, $state['enabled'] ? 'oui' : 'non', $state['rule'], $state['nextRunAt']?->format('Y-m-d H:i') ?? '—', $state['lastRunAt']?->format('Y-m-d H:i') ?? '—', $state['lastStatus'] ?? '—'];
        }
        $io->table(['Tâche', 'Active', 'Fréquence', 'Prochaine', 'Dernière', 'Résultat'], $rows);
        $beat = $this->scheduler->heartbeat();
        $io->writeln('Planificateur : '.(null === $beat ? 'jamais lancé' : 'dernier passage '.$beat->format('Y-m-d H:i:s')));

        return Command::SUCCESS;
    }
}
