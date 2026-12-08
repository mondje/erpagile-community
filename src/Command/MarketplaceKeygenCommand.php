<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\Module\Package\PackageSignature;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Paire de clés de signature des modules (outil de l'éditeur, pas du client).
 *
 * La clé secrète est écrite dans un fichier lisible par son seul propriétaire,
 * hors du projet ; elle n'est jamais affichée. La clé publique s'affiche : elle
 * se donne aux instances dans MARKETPLACE_PUBLIC_KEYS.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:marketplace:keygen', description: 'Crée la paire de clés qui signe les modules du Marketplace')]
final class MarketplaceKeygenCommand extends Command
{
    public function __construct(#[Autowire('%kernel.project_dir%')] private readonly string $projectDir)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('out', null, InputOption::VALUE_REQUIRED, 'Fichier où écrire la clé secrète (hors du projet)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $out = (string) $input->getOption('out');
        if ('' === $out) {
            $io->error('Indiquez --out=/chemin/hors/du/projet/marketplace-signing.key');

            return Command::INVALID;
        }

        $directory = realpath(\dirname($out));
        if (false === $directory) {
            $io->error('Le dossier de --out n\'existe pas.');

            return Command::FAILURE;
        }
        $path = $directory.'/'.basename($out);
        if (str_starts_with($path.'/', rtrim($this->projectDir, '/').'/')) {
            $io->error('La clé secrète ne doit pas être écrite dans le projet : elle finirait dans une sauvegarde ou un dépôt.');

            return Command::FAILURE;
        }
        if (file_exists($path)) {
            $io->error('Ce fichier existe déjà : il n\'est pas écrasé.');

            return Command::FAILURE;
        }

        $pair = PackageSignature::keyPair();
        $previous = umask(0o077);
        try {
            if (false === file_put_contents($path, $pair['secret']."\n", LOCK_EX)) {
                $io->error('Impossible d\'écrire la clé secrète.');

                return Command::FAILURE;
            }
        } finally {
            umask($previous);
        }
        chmod($path, 0o600);

        $io->success('Clé secrète écrite dans '.$path.' (lisible par vous seul). Gardez-en une copie hors ligne.');
        $io->writeln('Clé publique, à donner aux instances dans MARKETPLACE_PUBLIC_KEYS :');
        $io->writeln($pair['public']);

        return Command::SUCCESS;
    }
}
