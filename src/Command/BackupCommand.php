<?php

declare(strict_types=1);

namespace App\Command;

use App\Audit\AuditTrail;
use App\Core\Backup\BackupService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Sauvegarde complète de l'instance : base et fichiers des utilisateurs.
 *
 *   bin/console erpagile:backup                       dossier par défaut (BACKUP_DIR ou var/backups)
 *   bin/console erpagile:backup --dir=/mnt/nas --keep=30
 *   bin/console erpagile:backup --list
 *
 * Planifiée chaque nuit par cron (voir docs/SAUVEGARDE.md). Code de sortie non
 * nul en cas d'échec, pour que la supervision le voie.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:backup', description: 'Sauvegarde la base et les fichiers dans une archive datée')]
final class BackupCommand extends Command
{
    public function __construct(private readonly BackupService $backups, private readonly AuditTrail $audit)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('dir', null, InputOption::VALUE_REQUIRED, 'Dossier des sauvegardes')
            ->addOption('keep', null, InputOption::VALUE_REQUIRED, 'Nombre de sauvegardes à conserver (les plus anciennes sont supprimées)')
            ->addOption('list', null, InputOption::VALUE_NONE, 'Liste les sauvegardes du dossier sans en créer');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $dir = $input->getOption('dir') ?: null;

        if ($input->getOption('list')) {
            $rows = array_map(static fn (array $a) => [basename($a['path']), self::size($a['size'])], $this->backups->list($dir));
            [] === $rows ? $io->note('Aucune sauvegarde dans '.($dir ?? $this->backups->defaultDirectory()).'.') : $io->table(['Archive', 'Taille'], $rows);

            return Command::SUCCESS;
        }

        $keep = $input->getOption('keep');
        if (null !== $keep && (!ctype_digit((string) $keep) || (int) $keep < 1)) {
            $io->error('--keep attend un nombre entier positif.');

            return Command::INVALID;
        }

        try {
            $started = microtime(true);
            $archive = $this->backups->create($dir);
            $this->audit->record(AuditTrail::BACKUP, null, null, basename($archive), null, null, 'cli');
            $io->success(sprintf('Sauvegarde créée : %s (%s, %.1f s)', $archive, self::size((int) filesize($archive)), microtime(true) - $started));

            if (null !== $keep) {
                foreach ($this->backups->prune((int) $keep, $dir) as $removed) {
                    $io->writeln('Supprimée (rotation) : '.basename($removed));
                }
            }
        } catch (\Throwable $e) {
            $io->error('Sauvegarde impossible : '.$e->getMessage());

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private static function size(int $bytes): string
    {
        $units = ['o', 'Ko', 'Mo', 'Go'];
        $i = 0;
        $value = (float) $bytes;
        while ($value >= 1024 && $i < count($units) - 1) {
            $value /= 1024;
            ++$i;
        }

        return sprintf(0 === $i ? '%d %s' : '%.1f %s', $value, $units[$i]);
    }
}
