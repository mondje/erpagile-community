<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\Module\ModuleManager;
use App\Core\Module\VersionComparator;
use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Mise à niveau après l'arrivée d'un nouveau code (git pull, nouvelle image) :
 * une seule commande à la place de la suite migrations, synchronisation,
 * migrations des modules, écrans.
 *
 * 1. migrations du socle ;
 * 2. chaque module installé dont la version sur le disque est plus récente
 *    est mis à jour (migrations, crochet `upgrade`, applications), puis ses
 *    écrans et menus sont rejoués ;
 * 3. synchronisation des modules (nouveaux modules connus de la base) ;
 * 4. migrations de tous les modules installés (rattrapage).
 *
 * Sans rien de nouveau, elle ne change rien : on peut la lancer à chaque
 * démarrage (conteneur de production).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:upgrade', description: 'Met la base et les modules au niveau du code (après une mise à jour)')]
class UpgradeCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ModuleManager $manager,
        private readonly VersionComparator $versions,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $app = $this->getApplication();
        if (null === $app) {
            return Command::FAILURE;
        }
        $sub = static function (string $name, array $args = []) use ($app, $output): int {
            $command = $app->find($name);
            $input = new ArrayInput(['command' => $name] + $args);
            $input->setInteractive(false);

            return $command->run($input, $output);
        };

        $io->section('Migrations du socle');
        if (0 !== $sub('doctrine:migrations:migrate', ['--allow-no-migration' => true])) {
            return Command::FAILURE;
        }

        $io->section('Modules mis à jour');
        $updated = [];
        foreach ($this->em->getRepository(Module::class)->findBy(['installed' => true], ['code' => 'ASC']) as $module) {
            if (!$this->manager->isPresent($module->getCode())) {
                continue;
            }
            $manifest = include $this->manager->resolveModulePath($module->getCode()).'/module.php';
            $disk = is_array($manifest) ? (string) ($manifest['version'] ?? '') : '';
            if ('' !== $disk && $this->versions->isUpgrade($module->getVersion(), $disk)) {
                $io->writeln(sprintf('  %s : %s → %s', $module->getCode(), $module->getVersion(), $disk));
                $this->manager->update($module, $disk);
                $updated[] = $module->getCode();
            }
        }
        if ([] === $updated) {
            $io->writeln('  Aucun : tous les modules installés sont à jour.');
        }

        $io->section('Synchronisation des modules');
        if (0 !== $sub('erpagile:modules:sync')) {
            return Command::FAILURE;
        }

        // Instance neuve (avant l'assistant d'installation) : aucun module encore.
        if ($this->em->getRepository(Module::class)->count(['installed' => true]) > 0) {
            $io->section('Migrations des modules installés');
            if (0 !== $sub('erpagile:module:migrate')) {
                return Command::FAILURE;
            }
        }

        foreach ($updated as $code) {
            $io->section(sprintf('Écrans et menus : %s', $code));
            if (0 !== $sub('erpagile:module:reseed-ui', ['code' => $code])) {
                return Command::FAILURE;
            }
        }

        $io->success([] === $updated ? 'Base à jour.' : sprintf('Base à jour ; modules mis à jour : %s.', implode(', ', $updated)));

        return Command::SUCCESS;
    }
}
