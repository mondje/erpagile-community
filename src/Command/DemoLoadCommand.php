<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\Demo\DemoLoader;
use App\Entity\User;
use App\Shared\Enum\UserType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Charge une société de démonstration (données fictives) à côté des sociétés
 * réelles : clients, articles en stock, achats, ventes facturées et encaissées,
 * opportunités, salariés et paie du mois dernier, projet en cours.
 *
 *   bin/console erpagile:demo:load                  scénario de la Côte d'Ivoire
 *   bin/console erpagile:demo:load --admin=moi@societe.ci
 *
 * Les modules CRM, Inventaire, Achats, Comptabilité, RH, Paie et Projets
 * doivent être installés.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:demo:load', description: 'Charge une société de démonstration complète (données fictives)')]
final class DemoLoadCommand extends Command
{
    public function __construct(
        private readonly DemoLoader $loader,
        private readonly EntityManagerInterface $em,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('country', null, InputOption::VALUE_REQUIRED, 'Pays du scénario (localization/{pays}/demo.php)', 'ci')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Nom de la société de démonstration (par défaut celui du scénario, ou « Démo 2 — … » s\'il est pris)')
            ->addOption('admin', null, InputOption::VALUE_REQUIRED, 'Email de l\'administrateur au nom duquel les données sont saisies (par défaut : le premier)')
            ->addOption('users', null, InputOption::VALUE_NONE, 'Crée aussi les comptes de démonstration (droits fins), mots de passe affichés une seule fois');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = $input->getOption('admin');
        $admin = $email
            ? $this->em->getRepository(User::class)->findOneBy(['email' => $email])
            : $this->em->getRepository(User::class)->findOneBy(['userType' => UserType::ADMIN, 'isActive' => true], ['createdAt' => 'ASC']);

        if (!$admin instanceof User || !$admin->isAdmin()) {
            $io->error('Aucun administrateur actif trouvé : créez d\'abord le compte administrateur (assistant d\'installation).');

            return Command::FAILURE;
        }

        try {
            $started = microtime(true);
            $result = $this->loader->load($admin, (string) $input->getOption('country'), static fn (string $line) => $io->writeln('  · '.$line), $input->getOption('name'), (bool) $input->getOption('users'));
        } catch (\Throwable $e) {
            $io->error('Chargement interrompu : '.$e->getMessage());

            return Command::FAILURE;
        }

        if ([] !== $result['users']) {
            $io->section('Comptes de démonstration (mots de passe affichés une seule fois)');
            $io->table(['Rôle', 'Email', 'Mot de passe'], array_map(static fn (array $u) => [$u['role'], $u['email'], $u['password']], $result['users']));
        }

        $io->success(sprintf('Société « %s » chargée en %.1f s. Choisissez-la dans le sélecteur de société (connecté en %s).', $result['company'], microtime(true) - $started, $admin->getEmail()));

        return Command::SUCCESS;
    }
}
