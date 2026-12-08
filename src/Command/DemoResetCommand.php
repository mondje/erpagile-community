<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\Demo\PublicDemo;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Instance de démonstration publique : sauvegarde de l'installation de base
 * (--save-base), puis remise à zéro (base restaurée, démonstration rechargée).
 * Refusée hors DEMO_MODE=1 : elle efface toutes les données.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:demo:reset', description: 'Instance de démonstration publique : remise à zéro (DEMO_MODE=1).')]
final class DemoResetCommand extends Command
{
    public function __construct(private readonly PublicDemo $demo)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('save-base', null, InputOption::VALUE_NONE, 'Enregistre l\'installation actuelle comme base (administrateur, modules, licence), sans rien effacer')
            ->addOption('country', null, InputOption::VALUE_REQUIRED, 'Pays du scénario de démonstration', 'ci');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            if ($input->getOption('save-base')) {
                $io->success('Installation de base enregistrée : '.$this->demo->saveBase());

                return Command::SUCCESS;
            }
            $started = microtime(true);
            $result = $this->demo->reset((string) $input->getOption('country'), static fn (string $line) => $io->writeln('  · '.$line));
            $io->success(\sprintf('Démonstration remise à zéro en %.0f s : « %s », %d profils.', microtime(true) - $started, $result['company'], $result['accounts']));

            return Command::SUCCESS;
        } catch (\Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }
    }
}
