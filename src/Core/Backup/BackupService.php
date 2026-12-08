<?php

declare(strict_types=1);

namespace App\Core\Backup;

use App\Entity\Module;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\Process;

/**
 * Sauvegarde et restauration d'une instance.
 *
 * Une sauvegarde est une archive `erpagile-AAAAMMJJ-HHMMSS.tar.gz` qui contient :
 * - `manifest.json` : date, format, base, modules installés et leurs versions ;
 * - `database.dump` : la base complète, au format personnalisé de pg_dump ;
 * - `uploads/` : les fichiers déposés par les utilisateurs.
 *
 * Elle ne contient aucun secret (clés JWT, .env) : ceux-ci se conservent à
 * part, et une restauration sur un autre serveur garde les siens.
 *
 * La restauration remplace tout : schéma vidé puis rechargé d'un bloc
 * (`--single-transaction`), fichiers remplacés. Le code installé peut être plus
 * récent que la sauvegarde : l'appelant rejoue ensuite les migrations.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class BackupService
{
    public const FORMAT = 1;
    public const PATTERN = '/^erpagile-\d{8}-\d{6}\.tar\.gz$/';

    private readonly Filesystem $fs;

    public function __construct(
        private readonly Connection $connection,
        private readonly EntityManagerInterface $em,
        #[Autowire('%app.uploads_path%')] private readonly string $uploadsPath,
        #[Autowire('%app.backups_path%')] private readonly string $backupsPath,
        #[Autowire('%kernel.project_dir%')] private readonly string $projectDir,
    ) {
        $this->fs = new Filesystem();
    }

    public function defaultDirectory(): string
    {
        return $this->backupsPath;
    }

    /** Crée une sauvegarde et renvoie le chemin de l'archive. */
    public function create(?string $directory = null): string
    {
        $directory = rtrim($directory ?? $this->backupsPath, '/');
        $this->fs->mkdir($directory, 0750);

        $work = $this->tempDir('erpagile-backup-');
        try {
            $db = $this->database();
            $this->run(['pg_dump', '--format=custom', '--no-owner', '--no-privileges', '--file='.$work.'/database.dump', ...$this->connectionArgs($db)], $db['password'], 3600);

            if (is_dir($this->uploadsPath)) {
                $this->fs->mirror($this->uploadsPath, $work.'/uploads');
            } else {
                $this->fs->mkdir($work.'/uploads');
            }

            file_put_contents($work.'/manifest.json', json_encode($this->manifest($db), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));

            $archive = sprintf('%s/erpagile-%s.tar.gz', $directory, (new \DateTimeImmutable())->format('Ymd-His'));
            $this->run(['tar', '-czf', $archive, '-C', $work, 'manifest.json', 'database.dump', 'uploads'], null, 3600);
            @chmod($archive, 0640);

            return $archive;
        } finally {
            $this->fs->remove($work);
        }
    }

    /**
     * Garde les `$keep` sauvegardes les plus récentes du dossier.
     *
     * @return list<string> archives supprimées
     */
    public function prune(int $keep, ?string $directory = null): array
    {
        $archives = $this->list($directory);
        $removed = array_slice($archives, max(0, $keep));
        foreach ($removed as $archive) {
            $this->fs->remove($archive['path']);
        }

        return array_column($removed, 'path');
    }

    /**
     * Sauvegardes du dossier, la plus récente d'abord.
     *
     * @return list<array{path: string, size: int, date: string}>
     */
    public function list(?string $directory = null): array
    {
        $directory = rtrim($directory ?? $this->backupsPath, '/');
        $archives = [];
        foreach (is_dir($directory) ? (scandir($directory) ?: []) : [] as $name) {
            if (preg_match(self::PATTERN, $name)) {
                $path = $directory.'/'.$name;
                $archives[] = ['path' => $path, 'size' => (int) filesize($path), 'date' => substr($name, 9, 15)];
            }
        }
        usort($archives, static fn (array $a, array $b) => strcmp($b['date'], $a['date']));

        return $archives;
    }

    /**
     * Lit le manifeste d'une archive sans la restaurer.
     *
     * @return array<string, mixed>
     */
    public function inspect(string $archive): array
    {
        $this->assertArchive($archive);
        $process = new Process(['tar', '-xOzf', $archive, 'manifest.json']);
        $process->setTimeout(300)->run();
        $manifest = $process->isSuccessful() ? json_decode($process->getOutput(), true) : null;
        if (!is_array($manifest) || ($manifest['application'] ?? null) !== 'erpagile') {
            throw new \RuntimeException(sprintf('« %s » n\'est pas une sauvegarde ERP Agile (manifest.json absent ou illisible).', $archive));
        }
        if ((int) ($manifest['format'] ?? 0) > self::FORMAT) {
            throw new \RuntimeException(sprintf('Sauvegarde au format %d : mettez ERP Agile à jour avant de la restaurer.', $manifest['format']));
        }

        return $manifest;
    }

    /**
     * Remplace la base et les fichiers par ceux de l'archive.
     *
     * @return array<string, mixed> manifeste de la sauvegarde restaurée
     */
    public function restore(string $archive): array
    {
        $manifest = $this->inspect($archive);

        $work = $this->tempDir('erpagile-restore-');
        try {
            $this->run(['tar', '-xzf', $archive, '-C', $work], null, 3600);
            if (!is_file($work.'/database.dump')) {
                throw new \RuntimeException('Archive incomplète : database.dump absent.');
            }

            $db = $this->database();
            $this->em->clear();
            $this->connection->close();

            // Schéma vidé puis rechargé : une table créée depuis la sauvegarde
            // ne doit pas survivre à la restauration.
            $this->run(['psql', '--quiet', '--set=ON_ERROR_STOP=1', '--command=DROP SCHEMA IF EXISTS public CASCADE; CREATE SCHEMA public;', ...$this->connectionArgs($db)], $db['password'], 600);
            $this->run(['pg_restore', '--no-owner', '--no-privileges', '--single-transaction', '--exit-on-error', '--dbname='.$db['dbname'], ...$this->connectionArgs($db, false), $work.'/database.dump'], $db['password'], 3600);

            if (is_dir($work.'/uploads')) {
                // Empty the folder rather than delete it: in Docker it is a
                // mounted volume, which cannot be removed ("resource busy").
                if (is_dir($this->uploadsPath)) {
                    $this->fs->remove(new \FilesystemIterator($this->uploadsPath));
                }
                $this->fs->mirror($work.'/uploads', $this->uploadsPath);
            }

            return $manifest;
        } finally {
            $this->fs->remove($work);
        }
    }

    /** @return array<string, mixed> */
    private function manifest(array $db): array
    {
        $modules = [];
        foreach ($this->em->getRepository(Module::class)->findBy(['installed' => true], ['code' => 'ASC']) as $module) {
            $modules[$module->getCode()] = $module->getVersion();
        }

        return [
            'application' => 'erpagile',
            'format' => self::FORMAT,
            'createdAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'database' => ['driver' => 'pgsql', 'name' => $db['dbname'], 'server' => $this->connection->fetchOne('SHOW server_version')],
            'modules' => $modules,
            'host' => gethostname() ?: null,
        ];
    }

    /** @return array{host: ?string, port: ?int, user: ?string, password: ?string, dbname: string} */
    private function database(): array
    {
        $params = $this->connection->getParams();
        if (isset($params['url'])) {
            $url = parse_url((string) $params['url']) ?: [];
            $params += [
                'host' => $url['host'] ?? null,
                'port' => $url['port'] ?? null,
                'user' => isset($url['user']) ? urldecode($url['user']) : null,
                'password' => isset($url['pass']) ? urldecode($url['pass']) : null,
                'dbname' => ltrim((string) ($url['path'] ?? ''), '/'),
            ];
        }

        $driver = (string) ($params['driver'] ?? '');
        if (!str_contains($driver, 'pgsql') && !str_contains((string) ($params['url'] ?? ''), 'postgres')) {
            throw new \RuntimeException(sprintf('Sauvegarde prise en charge pour PostgreSQL uniquement (pilote « %s »).', $driver));
        }

        return [
            'host' => $params['host'] ?? null,
            'port' => isset($params['port']) ? (int) $params['port'] : null,
            'user' => $params['user'] ?? null,
            'password' => $params['password'] ?? null,
            'dbname' => (string) ($params['dbname'] ?? ''),
        ];
    }

    /** @return list<string> */
    private function connectionArgs(array $db, bool $withName = true): array
    {
        return array_values(array_filter([
            null !== $db['host'] ? '--host='.$db['host'] : null,
            null !== $db['port'] ? '--port='.$db['port'] : null,
            null !== $db['user'] ? '--username='.$db['user'] : null,
            '--no-password',
            $withName ? '--dbname='.$db['dbname'] : null,
        ]));
    }

    /** @param list<string> $command */
    private function run(array $command, ?string $password, int $timeout): void
    {
        $process = new Process($command, $this->projectDir, null === $password ? null : ['PGPASSWORD' => $password]);
        $process->setTimeout($timeout)->run();
        if (!$process->isSuccessful()) {
            throw new \RuntimeException(sprintf('%s a échoué : %s', $command[0], trim($process->getErrorOutput()) ?: trim($process->getOutput())));
        }
    }

    private function assertArchive(string $archive): void
    {
        if (!is_file($archive) || !is_readable($archive)) {
            throw new \RuntimeException(sprintf('Archive introuvable : %s', $archive));
        }
    }

    private function tempDir(string $prefix): string
    {
        $dir = sys_get_temp_dir().'/'.$prefix.bin2hex(random_bytes(6));
        $this->fs->mkdir($dir, 0700);

        return $dir;
    }
}
