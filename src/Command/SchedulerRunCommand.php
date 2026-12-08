<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\Schedule\JobResult;
use App\Core\Schedule\Scheduler;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Joue les tâches automatiques arrivées à échéance, une fois (à lancer chaque
 * minute par cron hors Docker) ; avec un nom, joue cette tâche tout de suite.
 *
 *   bin/console erpagile:scheduler:run
 *   bin/console erpagile:scheduler:run backup.daily
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:scheduler:run', description: 'Joue les tâches automatiques à échéance (ou une tâche donnée)')]
final class SchedulerRunCommand extends Command
{
    public function __construct(private readonly Scheduler $scheduler, private readonly TranslatorInterface $translator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('job', InputArgument::OPTIONAL, 'Nom de la tâche à jouer tout de suite (erpagile:scheduler:list)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $name = $input->getArgument('job');
        if (null !== $name) {
            if (null === $this->scheduler->job($name)) {
                $io->error(sprintf('Tâche inconnue : %s', $name));

                return Command::INVALID;
            }
            $results = [$name => $this->scheduler->runNow($name, 'command')];
        } else {
            $results = $this->scheduler->runDue();
            if (null === $results) {
                $io->note('Un autre planificateur est déjà en train de jouer les tâches.');

                return Command::SUCCESS;
            }
        }
        foreach ($results as $job => $result) {
            $io->writeln(sprintf('%s  %-8s  %s', $job, $result->status, self::describe($this->translator, $result)));
        }

        return array_filter($results, static fn (JobResult $r) => JobResult::ERROR === $r->status) ? Command::FAILURE : Command::SUCCESS;
    }

    public static function describe(TranslatorInterface $translator, JobResult $result): string
    {
        return $result->error ?? $translator->trans($result->key, $result->params, 'schedule', 'fr');
    }
}
