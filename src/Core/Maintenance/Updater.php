<?php

declare(strict_types=1);

namespace App\Core\Maintenance;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;

/**
 * Échange avec le conteneur de mise à jour (`deploy/updater`), dans une
 * installation par images Docker.
 *
 * L'ERP ne pilote jamais Docker lui-même : il dépose une demande
 * (`var/updater/request.json` : action et version, rien d'autre) que le
 * conteneur de mise à jour lit, exécute (sauvegarde, nouvelles images,
 * redémarrage) et dont il écrit l'avancement dans `status.json`. Le conteneur
 * ne connaît qu'une liste fermée d'actions.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class Updater
{
    public const ACTIONS = ['update', 'restart'];

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/updater')]
        private readonly string $directory,
    ) {
    }

    /** Conteneur de mise à jour déclaré (`UPDATER_ENABLED=1`) et dossier d'échange accessible. */
    public function enabled(): bool
    {
        return '1' === (string) ($_SERVER['UPDATER_ENABLED'] ?? $_ENV['UPDATER_ENABLED'] ?? '') && is_dir($this->directory) && is_writable($this->directory);
    }

    /**
     * Dépose une demande. Refusée si une autre est en cours.
     *
     * @return array<string, mixed>|string la demande, ou une clé d'erreur
     */
    public function request(string $action, ?string $version, string $by): array|string
    {
        if (!in_array($action, self::ACTIONS, true)) {
            return 'maintenance.unknown_action';
        }
        if (null !== $version && !preg_match('/^(latest|stable|\d+\.\d+\.\d+(-[0-9A-Za-z.]+)?)$/', $version)) {
            return 'maintenance.updater.bad_version';
        }
        $status = $this->status();
        if (in_array($status['state'] ?? null, ['pending', 'running'], true)) {
            return 'maintenance.updater.busy';
        }
        $request = [
            'id' => bin2hex(random_bytes(8)),
            'action' => $action,
            'version' => $version,
            'requestedAt' => (new \DateTimeImmutable())->format(\DATE_ATOM),
            'requestedBy' => $by,
        ];
        $fs = new Filesystem();
        $fs->dumpFile($this->directory.'/request.json', (string) json_encode($request, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $fs->dumpFile($this->directory.'/status.json', (string) json_encode(['id' => $request['id'], 'action' => $action, 'state' => 'pending', 'steps' => [], 'updatedAt' => $request['requestedAt']], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        return $request;
    }

    /** @return array<string, mixed> dernier état écrit par le conteneur de mise à jour */
    public function status(): array
    {
        $file = $this->directory.'/status.json';
        if (!is_file($file)) {
            return ['state' => 'idle'];
        }
        $status = json_decode((string) file_get_contents($file), true);
        if (!is_array($status)) {
            return ['state' => 'idle'];
        }
        // Demande jamais prise en charge : le conteneur de mise à jour ne tourne pas.
        if ('pending' === ($status['state'] ?? null) && is_file($this->directory.'/request.json')
            && filemtime($this->directory.'/request.json') < time() - 120) {
            $status['state'] = 'stalled';
        }

        return $status;
    }
}
