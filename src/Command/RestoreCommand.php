<?php

declare(strict_types=1);

namespace App\Command;

use App\Audit\AuditTrail;
use App\Core\Backup\BackupService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Restaure une sauvegarde : la base et les fichiers actuels sont remplacés.
 *
 *   bin/console erpagile:restore var/backups/erpagile-20261003-020000.tar.gz
 *
 * Par précaution, l'état actuel est d'abord sauvegardé (sauf --no-safety-backup).
 * Ensuite, les migrations sont rejouées : une sauvegarde plus ancienne que le
 * code installé est ainsi mise à niveau.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:restore', description: 'Restaure une sauvegarde (remplace la base et les fichiers)')]
final class RestoreCommand extends Command
{
    public function __construct(private readonly BackupService $backups, private readonly AuditTrail $audit)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('archive', InputArgument::REQUIRED, 'Archive erpagile-AAAAMMJJ-HHMMSS.tar.gz')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Ne pas demander de confirmation')
            ->addOption('no-safety-backup', null, InputOption::VALUE_NONE, 'Ne pas sauvegarder l\'état actuel avant de restaurer')
            ->addOption('skip-migrations', null, InputOption::VALUE_NONE, 'Ne pas rejouer les migrations après la restauration');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $archive = (string) $input->getArgument('archive');

        try {
            $manifest = $this->backups->inspect($archive);
        } catch (\Throwable $e) {
            $io->error($e->getMessage());

            return Command::FAILURE;
        }

        $io->definitionList(
            ['Sauvegarde du' => (string) ($manifest['createdAt'] ?? '?')],
            ['Serveur d\'origine' => (string) ($manifest['host'] ?? '?')],
            ['Base' => (string) ($manifest['database']['name'] ?? '?')],
            ['Modules' => implode(', ', array_map(static fn ($code, $version) => "{$code} {$version}", array_keys($manifest['modules'] ?? []), $manifest['modules'] ?? []))],
        );

        if (!$input->getOption('force') && !$io->confirm('Toutes les données actuelles seront remplacées par cette sauvegarde. Continuer ?', false)) {
            $io->note('Restauration annulée.');

            return Command::SUCCESS;
        }

        try {
            if (!$input->getOption('no-safety-backup')) {
                $io->writeln('Sauvegarde de l\'état actuel : '.$this->backups->create());
            }

            $this->backups->restore($archive);
            $io->writeln('Base et fichiers restaurés.');

            if (!$input->getOption('skip-migrations')) {
                foreach (['doctrine:migrations:migrate' => ['--allow-no-migration' => true], 'erpagile:module:migrate' => []] as $name => $arguments) {
                    $sub = new ArrayInput($arguments);
                    $sub->setInteractive(false);
                    $command = $this->getApplication()?->find($name);
                    if (null === $command || Command::SUCCESS !== $command->run($sub, $output)) {
                        $io->warning(sprintf('« %s » a échoué : relancez-la à la main.', $name));
                    }
                }
            }
        } catch (\Throwable $e) {
            $io->error('Restauration impossible : '.$e->getMessage());

            return Command::FAILURE;
        }

        try {
            $this->audit->record(AuditTrail::RESTORE, null, null, basename($archive), null, null, 'cli');
        } catch (\Throwable) {
            // Journal absent d'une sauvegarde ancienne non migrée : la restauration reste valable.
        }

        $io->success('Restauration terminée. Les utilisateurs doivent se reconnecter si les clés JWT ont changé.');

        return Command::SUCCESS;
    }
}
