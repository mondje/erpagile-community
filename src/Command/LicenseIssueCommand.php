<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\License\LicenseToken;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Émet une clé de licence (outil de l'éditeur ; le Marketplace fait de même
 * après paiement) : abonnements par module (--module), ou licence
 * d'acquisition de tout le logiciel (--ownership=AAAA-MM-JJ|perpetual).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:license:issue', description: 'Émet une clé de licence signée pour une instance (outil de l\'éditeur)')]
final class LicenseIssueCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addOption('key-file', null, InputOption::VALUE_REQUIRED, 'Clé secrète de signature (erpagile:marketplace:keygen)')
            ->addOption('instance', null, InputOption::VALUE_REQUIRED, 'Identifiant de l\'instance du client (erpagile:instance:id)')
            ->addOption('module', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'code:AAAA-MM-JJ (échéance), répétable')
            ->addOption('customer', null, InputOption::VALUE_REQUIRED, 'Nom du client')
            ->addOption('id', null, InputOption::VALUE_REQUIRED, 'Identifiant de la licence (par défaut : généré)')
            ->addOption('ownership', null, InputOption::VALUE_REQUIRED, 'Licence d\'acquisition (tous les modules payants) : AAAA-MM-JJ (échéance convenue) ou perpetual (sans échéance)')
            ->addOption('grace', null, InputOption::VALUE_REQUIRED, 'Délai de grâce en jours', '15');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $keyFile = (string) $input->getOption('key-file');
        $instance = strtolower((string) $input->getOption('instance'));
        if ('' === $keyFile || !is_readable($keyFile) || !preg_match('/^[0-9a-f-]{36}$/', $instance)) {
            $io->error('Indiquez --key-file (clé secrète) et --instance (identifiant d\'instance du client).');

            return Command::INVALID;
        }
        $modules = [];
        foreach ((array) $input->getOption('module') as $spec) {
            if (!preg_match('/^([a-z][a-z0-9_]{1,39}):(\d{4}-\d{2}-\d{2})$/', (string) $spec, $m)) {
                $io->error('--module attend code:AAAA-MM-JJ, par exemple payroll:2027-10-06.');

                return Command::INVALID;
            }
            $modules[$m[1]] = $m[2];
        }
        $ownership = false;
        $spec = $input->getOption('ownership');
        if (null !== $spec) {
            if ('perpetual' === $spec) {
                $ownership = null;
            } elseif (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $spec) && false !== \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $spec)) {
                $ownership = (string) $spec;
            } else {
                $io->error('--ownership attend AAAA-MM-JJ ou perpetual.');

                return Command::INVALID;
            }
        }
        if ([] === $modules && false === $ownership) {
            $io->error('Indiquez au moins un --module=code:AAAA-MM-JJ, ou --ownership.');

            return Command::INVALID;
        }

        $id = (string) ($input->getOption('id') ?: 'LIC-'.date('Y').'-'.strtoupper(bin2hex(random_bytes(4))));
        $token = LicenseToken::issue(trim((string) file_get_contents($keyFile)), $id, $instance, $modules, $input->getOption('customer'), null, (int) $input->getOption('grace'), $ownership);

        $io->success(sprintf('Licence %s émise%s.', $id, false === $ownership ? '' : (null === $ownership ? ' (acquisition sans échéance)' : ' (acquisition jusqu\'au '.$ownership.')')));
        $output->writeln($token);

        return Command::SUCCESS;
    }
}
