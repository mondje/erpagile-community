<?php

declare(strict_types=1);

namespace App\Core\Maintenance;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Exécutions des opérations d'entretien : une à la fois, en arrière-plan
 * (une migration ou une sauvegarde dépasse la durée d'une requête), suivies
 * depuis l'écran par leur état et leur journal.
 *
 * Chaque exécution est un fichier `var/maintenance/<env>/runs/<id>.json` (étapes,
 * état, auteur) et son journal `<id>.log`. Les 30 dernières sont gardées.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class MaintenanceRuns
{
    private const KEEP = 30;

    public function __construct(
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
    ) {
    }

    private function directory(): string
    {
        // Un dossier par environnement : les tests ne mêlent pas leurs exécutions à celles du serveur.
        return $this->projectDir.'/var/maintenance/'.$this->environment.'/runs';
    }

    /**
     * Prépare et lance une exécution. En environnement de test, elle n'est
     * que préparée : le test la joue lui-même (`erpagile:maintenance:run`).
     *
     * @param list<array{label: string, args: array<string, string>, argv: list<string>}> $steps
     * @param array<string, mixed>                                                        $params
     * @param array<string, string>                                                       $texts  textes traduits du journal (done, failed)
     *
     * @return array<string, mixed>|string l'exécution, ou une clé d'erreur
     */
    public function start(string $action, array $params, array $steps, string $by, array $texts = []): array|string
    {
        if (null !== $this->running()) {
            return 'maintenance.busy';
        }
        $id = (new \DateTimeImmutable())->format('Ymd-His').'-'.bin2hex(random_bytes(3));
        $run = [
            'id' => $id,
            'action' => $action,
            'params' => $params,
            'state' => 'pending',
            'by' => $by,
            'createdAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'startedAt' => null,
            'finishedAt' => null,
            'texts' => $texts,
            'steps' => array_map(static fn (array $s) => $s + ['state' => 'pending', 'exitCode' => null, 'startedAt' => null, 'finishedAt' => null], $steps),
        ];
        $this->save($run);
        $this->prune();

        if ('test' !== $this->environment) {
            $php = (new PhpExecutableFinder())->find(false) ?: 'php';
            // Détachée de la requête : elle continue après la réponse et la fermeture de l'onglet.
            Process::fromShellCommandline(
                'command -v setsid >/dev/null 2>&1 && S=setsid || S=; nohup $S "$PHP" bin/console erpagile:maintenance:run "$RUN" >/dev/null 2>&1 &',
                $this->projectDir,
                ['PHP' => $php, 'RUN' => $id],
            )->run();
        }

        return $run;
    }

    /** @return array<string, mixed>|null */
    public function find(string $id): ?array
    {
        if (!preg_match('/^\d{8}-\d{6}-[0-9a-f]{6}$/', $id)) {
            return null;
        }
        $file = $this->directory().'/'.$id.'.json';
        $run = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;

        return is_array($run) ? $run : null;
    }

    /** @param array<string, mixed> $run */
    public function save(array $run): void
    {
        (new Filesystem())->dumpFile($this->directory().'/'.$run['id'].'.json', (string) json_encode($run, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    public function logPath(string $id): string
    {
        return $this->directory().'/'.$id.'.log';
    }

    /** Fin du journal (les dernières lignes), pour l'écran. */
    public function logTail(string $id, int $lines = 400): string
    {
        $file = $this->logPath($id);
        if (!is_file($file)) {
            return '';
        }
        $content = (string) file_get_contents($file, false, null, max(0, (int) filesize($file) - 200_000));
        $rows = explode("\n", $content);

        return implode("\n", array_slice($rows, -$lines));
    }

    /** @return list<array<string, mixed>> les plus récentes d'abord */
    public function recent(int $limit = 10): array
    {
        $files = glob($this->directory().'/*.json') ?: [];
        rsort($files);
        $out = [];
        foreach (array_slice($files, 0, $limit) as $file) {
            $run = json_decode((string) file_get_contents($file), true);
            if (is_array($run)) {
                $out[] = $this->refreshState($run);
            }
        }

        return $out;
    }

    /** @return array<string, mixed>|null exécution en cours (ou en attente de démarrage) */
    public function running(): ?array
    {
        foreach ($this->recent(5) as $run) {
            if (in_array($run['state'], ['pending', 'running'], true)) {
                return $run;
            }
        }

        return null;
    }

    /**
     * Une exécution restée « en cours » sans signe de vie (processus tué,
     * serveur redémarré) ne bloque pas les suivantes.
     *
     * @param array<string, mixed> $run
     *
     * @return array<string, mixed>
     */
    public function refreshState(array $run): array
    {
        if (in_array($run['state'] ?? null, ['pending', 'running'], true)) {
            $log = $this->logPath((string) $run['id']);
            $last = is_file($log) ? (int) filemtime($log) : (int) strtotime((string) $run['createdAt']);
            $limit = 'pending' === $run['state'] ? 120 : 3600;
            if ($last < time() - $limit) {
                $run['state'] = 'interrupted';
            }
        }

        return $run;
    }

    private function prune(): void
    {
        $files = glob($this->directory().'/*.json') ?: [];
        rsort($files);
        foreach (array_slice($files, self::KEEP) as $file) {
            @unlink($file);
            @unlink(substr($file, 0, -5).'.log');
        }
    }
}
