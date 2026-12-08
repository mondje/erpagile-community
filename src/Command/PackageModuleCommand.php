<?php

declare(strict_types=1);

namespace App\Command;

use App\Core\Module\ModuleManager;
use App\Core\Module\Package\PackageSignature;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Construit et signe l'archive d'un module, ou de tous (--all), telle que le
 * Marketplace la sert (outil de l'éditeur). Les archives produites se publient
 * ensuite en une fois : marketplace:release:publish <dossier de sortie>.
 *
 * Produit `{code}-{version}.zip` (un seul dossier de premier niveau, fichiers
 * ordinaires, ordre stable) et `{code}-{version}.json` : code, version,
 * empreinte SHA-256 et signature, à renvoyer dans les en-têtes
 * X-Module-Version, X-Module-Sha256 et X-Module-Signature.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsCommand(name: 'erpagile:module:package', description: 'Construit et signe l\'archive d\'un module pour le Marketplace')]
final class PackageModuleCommand extends Command
{
    public function __construct(
        private readonly ModuleManager $manager,
        #[Autowire('%app.modules_path%')] private readonly string $modulesPath,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('code', InputArgument::OPTIONAL, 'Code du module (crm, payroll…)')
            ->addOption('all', null, InputOption::VALUE_NONE, 'Tous les modules présents')
            ->addOption('key-file', null, InputOption::VALUE_REQUIRED, 'Fichier de la clé secrète (erpagile:marketplace:keygen)')
            ->addOption('out', null, InputOption::VALUE_REQUIRED, 'Dossier de sortie', 'var/packages');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $keyFile = (string) $input->getOption('key-file');
        if ('' === $keyFile || !is_readable($keyFile)) {
            $io->error('Indiquez --key-file : le fichier de la clé secrète de signature.');

            return Command::INVALID;
        }
        $code = strtolower((string) $input->getArgument('code'));
        if ($input->getOption('all') === ('' !== $code)) {
            $io->error('Indiquez un code de module, ou --all (pas les deux).');

            return Command::INVALID;
        }

        $outDir = (string) $input->getOption('out');
        if (!is_dir($outDir) && !mkdir($outDir, 0o750, true) && !is_dir($outDir)) {
            $io->error('Dossier de sortie impossible à créer.');

            return Command::FAILURE;
        }

        $secret = trim((string) file_get_contents($keyFile));
        $rows = [];
        foreach ($input->getOption('all') ? $this->allCodes() : [$code] as $current) {
            try {
                $rows[] = $this->package($current, $outDir, $secret);
            } catch (\RuntimeException $e) {
                $io->error($current.' : '.$e->getMessage());

                return Command::FAILURE;
            }
        }

        $io->table(['Module', 'Version', 'Fichiers', 'SHA-256'], $rows);
        $io->success(sprintf('%d archive(s) signée(s) dans %s. Publication : marketplace:release:publish %s', count($rows), $outDir, $outDir));

        return Command::SUCCESS;
    }

    /** @return list<string> codes des modules à publier (sauf 'marketplace' => false), triés */
    private function allCodes(): array
    {
        $codes = [];
        foreach (glob(rtrim($this->modulesPath, '/').'/*/module.php') ?: [] as $file) {
            $manifest = (static fn (string $f): mixed => include $f)($file);
            if (is_array($manifest) && isset($manifest['code']) && false !== ($manifest['marketplace'] ?? true)) {
                $codes[] = strtolower((string) $manifest['code']);
            }
        }
        sort($codes);

        return $codes;
    }

    /** @return array{0: string, 1: string, 2: int, 3: string} */
    private function package(string $code, string $outDir, string $secret): array
    {
        $directory = $this->manager->resolveModulePath($code);
        $manifest = include $directory.'/module.php';
        $version = is_array($manifest) ? (string) ($manifest['version'] ?? '') : '';
        if ('' === $version) {
            throw new \RuntimeException('Le manifeste du module n\'a pas de version.');
        }

        $zipPath = rtrim($outDir, '/')."/{$code}-{$version}.zip";
        if (file_exists($zipPath)) {
            unlink($zipPath);
        }

        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            /** @var \SplFileInfo $file */
            if ($file->isLink()) {
                throw new \RuntimeException('Lien symbolique refusé : '.$file->getPathname());
            }
            if ($file->isFile() && !str_starts_with($file->getFilename(), '.')) {
                $files[] = substr($file->getPathname(), strlen($directory) + 1);
            }
        }
        sort($files);

        $top = basename($directory);
        $zip = new \ZipArchive();
        if (true !== $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::EXCL)) {
            throw new \RuntimeException('Archive impossible à créer.');
        }
        foreach ($files as $relative) {
            $name = $top.'/'.str_replace('\\', '/', $relative);
            $zip->addFile($directory.'/'.$relative, $name);
            $zip->setExternalAttributesName($name, \ZipArchive::OPSYS_UNIX, 0o100644 << 16);
            $zip->setMtimeName($name, 315532800);
        }
        $zip->close();

        $sha256 = (string) hash_file('sha256', $zipPath);
        $signature = PackageSignature::sign(PackageSignature::message($code, $version, $sha256), $secret);
        $meta = ['code' => $code, 'version' => $version, 'sha256' => $sha256, 'signature' => $signature];
        file_put_contents(rtrim($outDir, '/')."/{$code}-{$version}.json", json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");

        return [$code, $version, count($files), $sha256];
    }
}
