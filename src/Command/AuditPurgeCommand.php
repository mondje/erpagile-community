<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Rétention du journal d'audit : supprime les entrées plus anciennes que N
 * jours (365 au minimum ; la durée légale de conservation dépend du pays).
 *
 *   bin/console erpagile:audit:purge --older-than=1825
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:audit:purge', description: 'Supprime les entrées du journal d\'audit plus anciennes que N jours')]
final class AuditPurgeCommand extends Command
{
    private const MINIMUM_DAYS = 365;

    public function __construct(private readonly Connection $connection)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('older-than', null, InputOption::VALUE_REQUIRED, 'Âge en jours au-delà duquel les entrées sont supprimées (365 au moins)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $days = (string) $input->getOption('older-than');
        if (!ctype_digit($days) || (int) $days < self::MINIMUM_DAYS) {
            $io->error(sprintf('--older-than attend un nombre de jours, %d au moins.', self::MINIMUM_DAYS));

            return Command::INVALID;
        }

        $limit = (new \DateTimeImmutable())->modify(sprintf('-%d days', (int) $days))->format('Y-m-d H:i:s');
        $count = $this->connection->executeStatement('DELETE FROM audit_log WHERE occurred_at < :limit', ['limit' => $limit]);
        $io->success(sprintf('%d entrée(s) antérieure(s) au %s supprimée(s).', $count, substr($limit, 0, 10)));

        return Command::SUCCESS;
    }
}
