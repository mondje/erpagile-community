<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\License\LicenseException;
use App\Core\License\LicenseRegistry;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Active une clé de licence sur cette instance (équivalent de l'écran Applications).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:license:activate', description: 'Active une clé de licence sur cette instance')]
final class LicenseActivateCommand extends Command
{
    public function __construct(private readonly LicenseRegistry $licenses, private readonly TranslatorInterface $translator)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('token', InputArgument::REQUIRED, 'Clé de licence (EAL1.…)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $applied = $this->licenses->activate((string) $input->getArgument('token'));
        } catch (LicenseException $e) {
            $io->error($this->translator->trans($e->getMessage(), $e->params, 'validators', 'fr'));

            return Command::FAILURE;
        }
        foreach ($applied as $code) {
            $status = $this->licenses->status($code);
            $io->writeln(sprintf('  · %s : licence jusqu\'au %s', $code, $status['expiresAt']));
        }
        $io->success('Licence activée.');

        return Command::SUCCESS;
    }
}
