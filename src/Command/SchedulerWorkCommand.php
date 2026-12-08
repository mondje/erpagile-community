<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\Schedule\Scheduler;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Command\SignalableCommandInterface;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Planificateur permanent (conteneur `scheduler`) : chaque minute, joue les
 * tâches à échéance et donne signe de vie. S'arrête proprement au bout de
 * `--time-limit` secondes (le conteneur redémarre, mémoire et code frais) ou
 * sur un signal d'arrêt.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:scheduler:work', description: 'Planificateur permanent des tâches automatiques (chaque minute)')]
final class SchedulerWorkCommand extends Command implements SignalableCommandInterface
{
    private bool $stop = false;

    public function __construct(private readonly Scheduler $scheduler, private readonly TranslatorInterface $translator, private readonly LoggerInterface $logger)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('time-limit', null, InputOption::VALUE_REQUIRED, 'Arrêt au bout de N secondes', '3600');
    }

    public function getSubscribedSignals(): array
    {
        return \defined('SIGTERM') ? [\SIGTERM, \SIGINT] : [];
    }

    public function handleSignal(int $signal, int|false $previousExitCode = 0): int|false
    {
        $this->stop = true;

        return false;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $deadline = time() + max(60, (int) $input->getOption('time-limit'));
        $output->writeln(sprintf('[%s] Planificateur démarré (%d tâches).', date('Y-m-d H:i:s'), count($this->scheduler->jobs())));
        while (!$this->stop && time() < $deadline) {
            try {
                foreach ($this->scheduler->runDue() ?? [] as $job => $result) {
                    $output->writeln(sprintf('[%s] %s  %s  %s', date('Y-m-d H:i:s'), $job, $result->status, SchedulerRunCommand::describe($this->translator, $result)));
                }
            } catch (\Throwable $e) {
                // Base momentanément injoignable : on réessaie à la minute suivante.
                $this->logger->error('Planificateur : passage impossible', ['exception' => $e]);
                $output->writeln(sprintf('[%s] Passage impossible : %s', date('Y-m-d H:i:s'), $e->getMessage()));
            }
            // Jusqu'au début de la minute suivante, en restant attentif à l'arrêt.
            for ($wait = 60 - (int) date('s'); $wait > 0 && !$this->stop; --$wait) {
                sleep(1);
            }
        }

        return Command::SUCCESS;
    }
}
