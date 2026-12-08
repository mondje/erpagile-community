<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\Module\MigrationRunner;
use App\Entity\Company;
use App\Entity\Module;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Applique les migrations en attente d'un module déjà installé.
 *
 * Les migrations d'un module ne sont jouées qu'à son installation, et
 * `erpagile:modules:update` sort immédiatement quand la version du manifeste n'a
 * pas changé. Une migration ajoutée après l'installation n'atteignait donc jamais
 * l'instance : il fallait désinstaller le module — et perdre ses données — ou
 * pousser une nouvelle version du manifeste pour un simple correctif de schéma.
 *
 * MigrationRunner note chaque version appliquée dans module_migrations : cette
 * commande est donc idempotente, et se contente de rattraper ce qui manque.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(
    name: 'erpagile:module:migrate',
    description: 'Apply pending migrations of an installed module without bumping its version'
)]
class MigrateModuleCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly MigrationRunner $migrationRunner,
        private readonly string $modulesPath,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('code', InputArgument::OPTIONAL, 'Module code (e.g. crm); all installed modules if omitted');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $repository = $this->em->getRepository(Module::class);

        $code = $input->getArgument('code');
        $modules = null === $code
            ? $repository->findBy(['installed' => true])
            : array_filter([$repository->findOneBy(['code' => strtolower((string) $code)])]);

        if ([] === $modules) {
            $io->error(null === $code ? 'Aucun module installé.' : sprintf('Module "%s" introuvable.', $code));

            return Command::FAILURE;
        }

        foreach ($modules as $module) {
            if (!$module->isInstalled()) {
                $io->warning(sprintf('Module "%s" non installé : ignoré.', $module->getCode()));
                continue;
            }

            $path = $this->resolveModulePath($module->getCode());

            if (null === $path) {
                $io->warning(sprintf('Dossier introuvable pour "%s" : ignoré.', $module->getCode()));
                continue;
            }

            $before = $this->appliedCount($module->getCode());
            $this->migrationRunner->run($module->getCode(), $path);
            $applied = $this->appliedCount($module->getCode()) - $before;

            $provisioned = $this->provisionCompanies($path);
            $reseeded = $this->reseedInterface($path);

            $io->text(sprintf(
                '%s : %s%s%s',
                $module->getCode(),
                0 === $applied ? 'rien en attente' : sprintf('%d migration(s) appliquée(s)', $applied),
                $provisioned ? sprintf(', données de référence vérifiées pour %d société(s)', $provisioned) : '',
                $reseeded ? ', écrans mis à jour' : ''
            ));
        }

        $io->success('Migrations de module à jour.');

        return Command::SUCCESS;
    }

    /**
     * Une base installée avec une version antérieure d'un module n'a pas les
     * données de référence apparues depuis (types de congés, plan comptable,
     * entrepôt…). `provisionCompany()` est idempotent : il ne crée que ce qui manque.
     */
    private function provisionCompanies(string $modulePath): int
    {
        $class = sprintf('App\\Modules\\%s\\Installer\\Installer', basename($modulePath));

        if (!class_exists($class) || !method_exists($class, 'provisionCompany')) {
            return 0;
        }

        $installer = new $class();
        $companies = $this->em->getRepository(Company::class)->findAll();

        foreach ($companies as $company) {
            $installer->provisionCompany($this->em, $company);
        }
        $this->em->flush();

        return \count($companies);
    }

    /**
     * Les écrans (vues, menus) d'une version antérieure suivent ceux du code :
     * sans cela, une correction d'interface (un kanban devenu déplaçable…)
     * n'atteignait une base existante qu'après un reseed-ui oublié. Les
     * seeders font des upserts : aucune donnée métier n'est touchée.
     */
    private function reseedInterface(string $modulePath): bool
    {
        $segment = basename($modulePath);
        $done = false;
        foreach (['ViewSeeder', 'MenuSeeder'] as $suffix) {
            $class = sprintf('App\\Modules\\%s\\Seed\\%s%s', $segment, $segment, $suffix);
            if (class_exists($class)) {
                (new $class())->run($this->em);
                $done = true;
            }
        }
        $this->em->flush();

        return $done;
    }

    private function appliedCount(string $code): int
    {
        return (int) $this->em->getConnection()->fetchOne(
            'SELECT COUNT(*) FROM module_migrations WHERE module_code = ?',
            [strtoupper($code)]
        );
    }

    /**
     * Le dossier d'un module ne se déduit pas de son code par une règle unique
     * ('crm' → 'CRM', 'sales' → 'Sales') : on cherche celui dont le manifeste
     * porte ce code.
     */
    private function resolveModulePath(string $code): ?string
    {
        foreach (glob($this->modulesPath.'/*/module.php') ?: [] as $manifestPath) {
            $manifest = include $manifestPath;

            if (is_array($manifest) && ($manifest['code'] ?? null) === $code) {
                return \dirname($manifestPath);
            }
        }

        return null;
    }
}
