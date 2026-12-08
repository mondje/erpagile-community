<?php

declare(strict_types=1);

namespace App\Controller;

use App\Audit\AuditTrail;
use App\Core\Backup\BackupService;
use App\Core\Maintenance\MaintenanceCatalog;
use App\Core\Maintenance\MaintenanceRuns;
use App\Core\Maintenance\Updater;
use App\Shared\Enum\AuditAction;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Administration › Maintenance : l'entretien du serveur en boutons, pour qui
 * ne tape pas de lignes de commande (synchroniser les modules, appliquer les
 * migrations, rejouer les écrans, charger la démonstration, sauvegarder,
 * mettre à jour…). Administrateurs seulement ; chaque lancement est tracé
 * au journal d'audit.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/system/maintenance', name: 'system_maintenance_')]
class MaintenanceController extends AbstractController
{
    public function __construct(
        private readonly MaintenanceCatalog $catalog,
        private readonly MaintenanceRuns $runs,
        private readonly Updater $updater,
        private readonly AuditTrail $audit,
    ) {
    }

    #[Route(path: '', name: 'status', methods: ['GET'])]
    public function status(EntityManagerInterface $em, BackupService $backups, #[Autowire('%kernel.project_dir%')] string $projectDir, #[Autowire('%kernel.environment%')] string $environment): Response
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');
        $database = true;
        try {
            $em->getConnection()->executeQuery('SELECT 1');
        } catch (\Throwable) {
            $database = false;
        }
        $free = @disk_free_space($projectDir);
        $total = @disk_total_space($projectDir);

        return $this->json([
            'server' => [
                'version' => is_file($projectDir.'/VERSION') ? trim((string) file_get_contents($projectDir.'/VERSION')) : null,
                'mode' => $this->catalog->mode(),
                'environment' => $environment,
                'php' => \PHP_VERSION,
                'database' => $database,
                'git' => 'source' === $this->catalog->mode() ? $this->git($projectDir) : null,
                'disk' => false === $free || false === $total ? null : ['free' => (int) $free, 'total' => (int) $total],
                'modules' => count($this->catalog->installedModules()),
            ],
            'actions' => array_map(fn (array $a) => $a + ['reasonText' => null === $a['reason'] ? null : $this->trans($a['reason'])], $this->catalog->actions()),
            'runs' => array_map(fn (array $r) => $this->summary($r), $this->runs->recent()),
            'updater' => ['enabled' => $this->updater->enabled()] + $this->updater->status(),
            'backups' => array_map(static fn (array $b) => ['name' => basename($b['path']), 'size' => $b['size'], 'date' => $b['date']], array_slice($backups->list(), 0, 10)),
        ]);
    }

    #[Route(path: '/run', name: 'run', methods: ['POST'])]
    public function run(Request $request): Response
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');
        $data = json_decode((string) $request->getContent(), true) ?: [];
        $action = (string) ($data['action'] ?? '');
        $params = is_array($data['params'] ?? null) ? $data['params'] : [];
        $by = (string) $this->getUserOrThrow()->getEmail();

        if ('update_server' === $action) {
            $requested = $this->updater->enabled() ? $this->updater->request('update', isset($params['version']) && '' !== $params['version'] ? (string) $params['version'] : null, $by) : 'maintenance.reason.no_updater';
            if (is_string($requested)) {
                return $this->refuse($requested);
            }
            $this->audit->record(AuditAction::MAINTENANCE->value, 'maintenance', $requested['id'], $this->trans('maintenance.action.update_server'));

            return $this->json(['updater' => $requested + ['state' => 'pending']], Response::HTTP_ACCEPTED);
        }

        $plan = $this->catalog->plan($action, $params);
        if (is_string($plan)) {
            return $this->refuse($plan);
        }
        $plan = array_map(fn (array $s) => $s + ['title' => $this->trans($s['label'], $s['args'])]
            + (isset($s['hint']) ? ['hintText' => $this->trans($s['hint'])] : []), $plan);
        $run = $this->runs->start($action, $params, $plan, $by, [
            'done' => $this->trans('maintenance.log.done'),
            'failed' => $this->trans('maintenance.log.failed'),
        ]);
        if (is_string($run)) {
            return $this->refuse($run, Response::HTTP_CONFLICT);
        }
        $this->audit->record(AuditAction::MAINTENANCE->value, 'maintenance', (string) $run['id'], $this->trans('maintenance.action.'.$action));

        return $this->json(['run' => $this->summary($run)], Response::HTTP_ACCEPTED);
    }

    #[Route(path: '/runs/{id}', name: 'run_show', requirements: ['id' => '\d{8}-\d{6}-[0-9a-f]{6}'], methods: ['GET'])]
    public function show(string $id): Response
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');
        $run = $this->runs->find($id);
        if (null === $run) {
            throw $this->createNotFoundException();
        }

        return $this->json(['run' => $this->summary($this->runs->refreshState($run)), 'log' => $this->runs->logTail($id)]);
    }

    #[Route(path: '/updater', name: 'updater', methods: ['GET'])]
    public function updater(): Response
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');

        return $this->json(['enabled' => $this->updater->enabled()] + $this->updater->status());
    }

    /** Téléchargement d'une sauvegarde, pour la garder hors du serveur. */
    #[Route(path: '/backups/{name}', name: 'backup_download', requirements: ['name' => 'erpagile-\d{8}-\d{6}\.tar\.gz'], methods: ['GET'])]
    public function backup(string $name, BackupService $backups): Response
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');
        foreach ($backups->list() as $backup) {
            if (basename($backup['path']) === $name) {
                $this->audit->record(AuditAction::MAINTENANCE->value, 'backup', $name, $this->trans('maintenance.backup_downloaded'));
                $response = new BinaryFileResponse($backup['path']);
                $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name);

                return $response;
            }
        }
        throw $this->createNotFoundException();
    }

    /**
     * @param array<string, mixed> $run
     *
     * @return array<string, mixed>
     */
    private function summary(array $run): array
    {
        $run['title'] = $this->trans('maintenance.action.'.$run['action']);
        $run['steps'] = array_map(static fn (array $s) => array_diff_key($s, ['argv' => true]), $run['steps']);

        return $run;
    }

    /** @return array{branch: ?string, commit: ?string, date: ?string}|null */
    private function git(string $projectDir): ?array
    {
        $head = $projectDir.'/.git/HEAD';
        if (!is_file($head)) {
            return null;
        }
        $ref = trim((string) file_get_contents($head));
        $branch = str_starts_with($ref, 'ref: refs/heads/') ? substr($ref, 16) : null;
        $commit = null === $branch ? $ref : trim((string) @file_get_contents($projectDir.'/.git/refs/heads/'.$branch));
        if ('' === $commit && null !== $branch && is_file($projectDir.'/.git/packed-refs')) {
            foreach (file($projectDir.'/.git/packed-refs') ?: [] as $line) {
                if (str_ends_with(trim($line), 'refs/heads/'.$branch)) {
                    $commit = substr(trim($line), 0, 40);
                }
            }
        }

        return ['branch' => $branch, 'commit' => '' === $commit ? null : substr($commit, 0, 7), 'date' => null];
    }

    /** @param array<string, string> $args */
    private function trans(string $key, array $args = []): string
    {
        return $this->getTranslator()->trans($key, $args, 'maintenance');
    }

    private function refuse(string $key, int $status = Response::HTTP_UNPROCESSABLE_ENTITY): Response
    {
        $message = $this->trans($key);

        return $this->json(['title' => $message, 'violations' => ['action' => [$message]]], $status);
    }
}
