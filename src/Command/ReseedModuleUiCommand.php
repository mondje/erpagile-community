<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Menu;
use App\Entity\Module;
use App\Entity\ModuleView;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Rejoue les seeders de vues et de menus d'un module installé.
 *
 * Les descripteurs (vues, menus) décrivent l'interface : le frontend ne fait que
 * les suivre. Or leurs seeders ne tournent qu'à l'installation du module, et ils
 * sont idempotents — corriger une colonne, un endpoint ou un libellé restait donc
 * sans effet sur toute base déjà installée, sauf à désinstaller le module et perdre
 * ses données. Cette commande est le chemin manquant entre les deux.
 *
 * `--force` supprime d'abord les descripteurs existants du module : sans cela les
 * gardes d'idempotence des seeders sortent immédiatement. Les données métier ne
 * sont jamais touchées, seulement la description de l'interface.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(
    name: 'erpagile:module:reseed-ui',
    description: 'Replay a module view and menu seeders (descriptors only, never business data)'
)]
class ReseedModuleUiCommand extends Command
{
    public function __construct(private readonly EntityManagerInterface $em)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::REQUIRED, 'Module code (e.g. crm)')
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Delete existing views and menus first');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $code = strtolower((string) $input->getArgument('code'));

        $module = $this->em->getRepository(Module::class)->findOneBy(['code' => $code]);

        if (!$module) {
            $io->error(sprintf('Module "%s" introuvable.', $code));

            return Command::FAILURE;
        }

        if (!$module->isInstalled()) {
            $io->error(sprintf('Module "%s" non installé : utilisez erpagile:module:install.', $code));

            return Command::FAILURE;
        }

        $segment = $this->namespaceSegment($code);
        $seeders = array_filter([
            sprintf('App\\Modules\\%s\\Seed\\%sViewSeeder', $segment, $segment),
            sprintf('App\\Modules\\%s\\Seed\\%sMenuSeeder', $segment, $segment),
        ], 'class_exists');

        if ([] === $seeders) {
            $io->warning(sprintf('Aucun seeder de vues ou de menus pour "%s".', $code));

            return Command::SUCCESS;
        }

        if ($input->getOption('force')) {
            $views = $this->purge(ModuleView::class, $module);
            $menus = $this->purge(Menu::class, $module);
            $io->text(sprintf('Supprimés : %d vue(s), %d menu(s).', $views, $menus));
        }

        foreach ($seeders as $class) {
            $seeder = new $class();
            $seeder->run($this->em);
            $io->text(sprintf('Rejoué : %s', (new \ReflectionClass($class))->getShortName()));
        }

        $this->em->clear();
        $module = $this->em->getRepository(Module::class)->findOneBy(['code' => $code]);

        $io->success(sprintf(
            'Module "%s" : %d vue(s), %d menu(s).',
            $code,
            $this->em->getRepository(ModuleView::class)->count(['module' => $module]),
            $this->em->getRepository(Menu::class)->count(['module' => $module])
        ));

        return Command::SUCCESS;
    }

    /**
     * @param class-string $entityClass
     */
    private function purge(string $entityClass, Module $module): int
    {
        // Les menus sont hiérarchiques : la cascade de la clé étrangère
        // parent_id emporte les enfants, mais l'ORM les a déjà chargés — on
        // supprime donc par lot, puis on vide l'unité de travail.
        $rows = $this->em->getRepository($entityClass)->findBy(['module' => $module]);

        foreach ($rows as $row) {
            $this->em->remove($row);
        }

        $this->em->flush();
        $this->em->clear();

        return count($rows);
    }

    /**
     * Le dossier d'un module ne se déduit pas de son code par une règle unique
     * ('crm' → 'CRM', 'sales' → 'Sales') : on cherche le dossier qui existe.
     */
    private function namespaceSegment(string $code): string
    {
        // Le dossier réel, et non class_exists() : PHP ignore la casse des noms
        // de classes déjà chargées, si bien que « PAYROLL » passait pour
        // « Payroll » et que les seeders, eux, restaient introuvables.
        $modules = dirname(__DIR__).'/Modules';
        foreach (array_unique([strtoupper($code), ucfirst($code), str_replace(' ', '', ucwords(str_replace('_', ' ', $code))), $code]) as $candidate) {
            if (is_file(sprintf('%s/%s/Installer/Installer.php', $modules, $candidate))) {
                return $candidate;
            }
        }

        return strtoupper($code);
    }
}
