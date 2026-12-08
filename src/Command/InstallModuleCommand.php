<?php

namespace App\Command;

use App\Core\Module\CacheReset;
use App\Core\Module\ModuleInstaller;
use App\Core\Module\ModuleRestartRequired;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(
    name: 'erpagile:module:install',
    description: 'Install a module'
)]
class InstallModuleCommand extends Command
{
    public function __construct(
        private readonly ModuleInstaller $installer,
        private readonly CacheReset $cache,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument(name: 'code', mode: InputArgument::REQUIRED, description: 'Module code');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $code = strtolower($input->getArgument(name: 'code'));

        $output->writeln(sprintf('<info>Installing module "%s"...</info>', $code));

        try {
            $this->installer->installWithDependencies([$code]);

            $output->writeln('<info>Module installed successfully.</info>');

            return Command::SUCCESS;
        } catch (ModuleRestartRequired $e) {
            // Archives téléchargées : la commande se relance dans un processus
            // qui construit son propre cache (il connaît les nouveaux modules),
            // sans toucher au cache que ce processus-ci utilise encore. Le cache
            // de l'application est reconstruit à la fin (CacheReset).
            $output->writeln(sprintf('<info>Downloaded: %s. Finishing the installation…</info>', implode(', ', $e->codes)));
            $cacheDir = $this->projectDir.'/var/cache/install-'.bin2hex(random_bytes(4));
            $process = new Process([\PHP_BINARY, $this->projectDir.'/bin/console', 'erpagile:module:install', $code], $this->projectDir, ['APP_CACHE_DIR' => $cacheDir]);
            $process->setTimeout(900);
            try {
                $status = $process->run(static fn (string $type, string $buffer) => $output->write($buffer));
            } finally {
                (new Filesystem())->remove($cacheDir);
            }
            $this->cache->schedule();

            return $status;
        } catch (\Throwable $e) {
            $output->writeln('<error>Installation failed:</error>');
            $output->writeln($e->getMessage());

            return Command::FAILURE;
        }
    }
}
