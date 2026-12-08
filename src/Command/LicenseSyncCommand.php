<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\License\LicenseException;
use App\Core\License\LicenseSync;
use App\Core\Module\Package\MarketplaceException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Récupère et active la licence en cours de l'installation auprès du
 * Marketplace (à planifier une fois par jour, par exemple).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:license:sync', description: 'Récupère la licence de cette installation auprès du Marketplace')]
final class LicenseSyncCommand extends Command
{
    public function __construct(private readonly LicenseSync $sync, private readonly TranslatorInterface $translator)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        try {
            $result = $this->sync->sync();
        } catch (MarketplaceException|LicenseException $e) {
            $io->error($this->translator->trans($e->getMessage(), $e->params, 'validators', 'fr'));

            return Command::FAILURE;
        }

        match ($result['status']) {
            'updated' => $io->success('Licence activée pour : '.implode(', ', $result['applied']).'.'),
            'unchanged' => $io->success('La licence en place est déjà la plus récente.'),
            default => $io->note('Aucun abonnement pour cette installation sur le Marketplace.'),
        };

        return Command::SUCCESS;
    }
}
