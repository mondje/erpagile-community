<?php

declare(strict_types=1);

namespace App\Core\Schedule;

use App\Core\License\LicenseRegistry;
use App\Core\Notification\Notifier;
use Doctrine\DBAL\Connection;
use Doctrine\Persistence\ManagerRegistry;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;

/**
 * Planificateur des tâches automatiques : état en base (`scheduled_jobs`),
 * journal (`scheduled_job_runs`, 500 dernières exécutions), verrou PostgreSQL
 * pour qu'une seule exécution tourne même si deux planificateurs démarrent,
 * signe de vie (`scheduler_heartbeat`) pour que l'écran dise s'il tourne.
 * Une tâche dont le module est absent ou en lecture seule (licence) est
 * sautée ; une erreur est notée sans arrêter les autres tâches.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Scheduler
{
    public const HEARTBEAT = 'scheduler_heartbeat';
    private const LOCK = 7_310_021;
    private const KEEP_RUNS = 500;
    private const FORMAT = 'Y-m-d H:i:s';

    /** @var array<string, ScheduledJob> */
    private array $jobs = [];

    /** @param iterable<ScheduledJob> $jobs */
    public function __construct(
        #[AutowireIterator(ScheduledJob::TAG)] iterable $jobs,
        private readonly Connection $db,
        private readonly ManagerRegistry $doctrine,
        private readonly LicenseRegistry $licenses,
        private readonly LoggerInterface $logger,
        private readonly Notifier $notifier,
    ) {
        foreach ($jobs as $job) {
            $this->jobs[$job->name()] = $job;
        }
        ksort($this->jobs);
    }

    /** @return array<string, ScheduledJob> */
    public function jobs(): array
    {
        return $this->jobs;
    }

    public function job(string $name): ?ScheduledJob
    {
        return $this->jobs[$name] ?? null;
    }

    /**
     * État de chaque tâche (créé avec les valeurs par défaut au premier passage).
     *
     * @return array<string, array{name: string, enabled: bool, rule: string, options: array<string, int>, nextRunAt: ?\DateTimeImmutable, lastRunAt: ?\DateTimeImmutable, lastStatus: ?string, runCount: int, failCount: int, requested: bool}>
     */
    public function states(?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $rows = [];
        foreach ($this->db->fetchAllAssociative('SELECT * FROM scheduled_jobs') as $row) {
            $rows[$row['name']] = $row;
        }
        $states = [];
        foreach ($this->jobs as $name => $job) {
            if (!isset($rows[$name])) {
                $rule = $job->defaultRule();
                $this->db->executeStatement(
                    'INSERT INTO scheduled_jobs (name, enabled, rule, options, next_run_at, requested, run_count, fail_count, updated_at) VALUES (?, ?, ?, ?, ?, false, 0, 0, ?) ON CONFLICT (name) DO NOTHING',
                    [$name, $job->enabledByDefault() ? 1 : 0, $rule, '{}', ScheduleRule::parse($rule)->next($now)->format(self::FORMAT), $now->format(self::FORMAT)],
                    [\PDO::PARAM_STR, \PDO::PARAM_BOOL],
                );
                $rows[$name] = $this->db->fetchAssociative('SELECT * FROM scheduled_jobs WHERE name = ?', [$name]);
            }
            $row = $rows[$name];
            $states[$name] = [
                'name' => $name,
                'enabled' => (bool) $row['enabled'],
                'rule' => ScheduleRule::isValid((string) $row['rule']) ? (string) $row['rule'] : $job->defaultRule(),
                'options' => $this->options($job, json_decode((string) $row['options'], true) ?: []),
                'nextRunAt' => self::date($row['next_run_at']),
                'lastRunAt' => self::date($row['last_run_at']),
                'lastStatus' => $row['last_status'],
                'runCount' => (int) $row['run_count'],
                'failCount' => (int) $row['fail_count'],
                'requested' => (bool) $row['requested'],
            ];
        }

        return $states;
    }

    /**
     * Joue les tâches arrivées à échéance. Renvoie les résultats par tâche ;
     * `null` si un autre planificateur tient déjà le verrou.
     *
     * @return array<string, JobResult>|null
     */
    public function runDue(?\DateTimeImmutable $now = null): ?array
    {
        $now ??= new \DateTimeImmutable();
        $this->beat($now);
        if (!$this->lock()) {
            return null;
        }
        try {
            $results = [];
            foreach ($this->states($now) as $name => $state) {
                $due = $state['enabled'] && null !== $state['nextRunAt'] && $state['nextRunAt'] <= $now;
                if ($due || $state['requested']) {
                    $results[$name] = $this->execute($name, $state, $due ? 'schedule' : 'requested');
                }
            }

            return $results;
        } finally {
            $this->unlock();
        }
    }

    /** Joue une tâche tout de suite (commande), activée ou non. */
    public function runNow(string $name, string $trigger = 'manual'): JobResult
    {
        $state = $this->states()[$name] ?? null;
        if (null === $state) {
            throw new \InvalidArgumentException('job.unknown');
        }
        if (!$this->lock()) {
            return JobResult::skipped('run.locked');
        }
        try {
            return $this->execute($name, $state, $trigger);
        } finally {
            $this->unlock();
        }
    }

    /** Demande au planificateur de la jouer à son prochain passage (dans la minute), même désactivée. */
    public function requestRun(string $name): void
    {
        $this->job($name) ?? throw new \InvalidArgumentException('job.unknown');
        $this->states();
        $this->db->executeStatement('UPDATE scheduled_jobs SET requested = true, updated_at = ? WHERE name = ?', [(new \DateTimeImmutable())->format(self::FORMAT), $name]);
    }

    /**
     * Réglage d'une tâche par l'administrateur.
     *
     * @param array<string, mixed>|null $options
     *
     * @throws \InvalidArgumentException clé `schedule` du refus
     */
    public function configure(string $name, ?bool $enabled, ?string $rule, ?array $options): void
    {
        $job = $this->job($name) ?? throw new \InvalidArgumentException('job.unknown');
        $state = $this->states()[$name];
        $now = new \DateTimeImmutable();
        $next = $state['nextRunAt'];
        if (null !== $rule && $rule !== $state['rule']) {
            $next = ScheduleRule::parse($rule)->next($now);
        }
        if (true === $enabled && !$state['enabled']) {
            $next = ScheduleRule::parse($rule ?? $state['rule'])->next($now);
        }
        $clean = $state['options'];
        foreach ($options ?? [] as $key => $value) {
            $spec = $job->options()[$key] ?? throw new \InvalidArgumentException('option.unknown');
            if (!is_numeric($value) || (int) $value != $value || (int) $value < $spec['min'] || (int) $value > $spec['max']) {
                throw new \InvalidArgumentException('option.range');
            }
            $clean[$key] = (int) $value;
        }
        $this->db->executeStatement(
            'UPDATE scheduled_jobs SET enabled = ?, rule = ?, options = ?, next_run_at = ?, updated_at = ? WHERE name = ?',
            [$enabled ?? $state['enabled'], $rule ?? $state['rule'], json_encode($clean), $next?->format(self::FORMAT), $now->format(self::FORMAT), $name],
            [\PDO::PARAM_BOOL],
        );
    }

    /** @return list<array<string, mixed>> exécutions récentes */
    public function runs(?string $name = null, int $limit = 50): array
    {
        $sql = 'SELECT * FROM scheduled_job_runs'.(null !== $name ? ' WHERE job = ?' : '').' ORDER BY started_at DESC, id DESC LIMIT '.max(1, min(200, $limit));

        return $this->db->fetchAllAssociative($sql, null !== $name ? [$name] : []);
    }

    /** Dernier signe de vie du planificateur. */
    public function heartbeat(): ?\DateTimeImmutable
    {
        $value = $this->db->fetchOne('SELECT setting_value FROM instance_settings WHERE setting_key = ?', [self::HEARTBEAT]);

        return false === $value ? null : (\DateTimeImmutable::createFromFormat(self::FORMAT, (string) $value) ?: null);
    }

    public function beat(?\DateTimeImmutable $now = null): void
    {
        $this->db->executeStatement(
            'INSERT INTO instance_settings (setting_key, setting_value, updated_at) VALUES (?, ?, NOW()) ON CONFLICT (setting_key) DO UPDATE SET setting_value = EXCLUDED.setting_value, updated_at = NOW()',
            [self::HEARTBEAT, ($now ?? new \DateTimeImmutable())->format(self::FORMAT)],
        );
    }

    /** @param array{rule: string, options: array<string, int>} $state */
    private function execute(string $name, array $state, string $trigger): JobResult
    {
        $job = $this->jobs[$name];
        $started = new \DateTimeImmutable();
        $this->db->insert('scheduled_job_runs', ['job' => $name, 'started_at' => $started->format(self::FORMAT), 'status' => 'running', 'run_trigger' => $trigger, 'message_params' => '{}']);
        $runId = (int) $this->db->lastInsertId();

        try {
            $result = $this->guard($job) ?? $job->run($started, $state['options']);
        } catch (\Throwable $e) {
            $this->logger->error('Tâche automatique en erreur', ['job' => $name, 'exception' => $e]);
            $result = JobResult::error($e->getMessage());
        } finally {
            $this->resetDoctrine();
        }

        $finished = new \DateTimeImmutable();
        $this->db->update('scheduled_job_runs', [
            'finished_at' => $finished->format(self::FORMAT), 'status' => $result->status,
            'message_key' => $result->key, 'message_params' => json_encode($result->params, JSON_UNESCAPED_UNICODE), 'error' => $result->error,
        ], ['id' => $runId]);
        $next = ScheduleRule::parse($state['rule'])->next($finished > $started ? $finished : $started);
        $this->db->executeStatement(
            'UPDATE scheduled_jobs SET requested = false, last_run_at = ?, last_status = ?, next_run_at = ?, run_count = run_count + 1, fail_count = fail_count + ?, updated_at = ? WHERE name = ?',
            [$started->format(self::FORMAT), $result->status, $next->format(self::FORMAT), JobResult::ERROR === $result->status ? 1 : 0, $finished->format(self::FORMAT), $name],
        );
        $this->db->executeStatement('DELETE FROM scheduled_job_runs WHERE id IN (SELECT id FROM scheduled_job_runs ORDER BY started_at DESC, id DESC OFFSET '.self::KEEP_RUNS.')');

        // Échec : les administrateurs sont prévenus, une fois par série d'échecs.
        if (JobResult::ERROR === $result->status && JobResult::ERROR !== ($state['lastStatus'] ?? null)) {
            $this->notifier->notify($this->notifier->admins(), 'scheduler', 'scheduler.failed', [
                '%job%' => ['key' => 'job.'.$name.'.label', 'domain' => 'schedule'],
                '%reason%' => mb_substr((string) ($result->error ?? $result->key), 0, 200),
            ], '/admin/schedule');
        }

        return $result;
    }

    /** Module absent ou licence en lecture seule : la tâche est sautée. */
    private function guard(ScheduledJob $job): ?JobResult
    {
        $module = $job->module();
        if (null === $module) {
            return null;
        }
        $installed = $this->db->fetchOne('SELECT installed FROM modules WHERE code = ?', [$module]);
        if (!$installed) {
            return JobResult::skipped('run.module_missing', ['%module%' => $module]);
        }
        if (null !== $this->licenses->blockedWrite($module, '/api/'.$module)) {
            return JobResult::skipped('run.read_only', ['%module%' => $module]);
        }

        return null;
    }

    /** Après chaque tâche : gestionnaire d'entités vidé (et rouvert après une erreur). */
    private function resetDoctrine(): void
    {
        $em = $this->doctrine->getManager();
        if (method_exists($em, 'isOpen') && !$em->isOpen()) {
            $this->doctrine->resetManager();

            return;
        }
        $em->clear();
    }

    private function lock(): bool
    {
        return (bool) $this->db->fetchOne('SELECT pg_try_advisory_lock(?)', [self::LOCK]);
    }

    private function unlock(): void
    {
        $this->db->fetchOne('SELECT pg_advisory_unlock(?)', [self::LOCK]);
    }

    /**
     * @param array<string, mixed> $saved
     *
     * @return array<string, int>
     */
    private function options(ScheduledJob $job, array $saved): array
    {
        $options = [];
        foreach ($job->options() as $key => $spec) {
            $value = isset($saved[$key]) && is_numeric($saved[$key]) ? (int) $saved[$key] : $spec['default'];
            $options[$key] = max($spec['min'], min($spec['max'], $value));
        }

        return $options;
    }

    private static function date(mixed $value): ?\DateTimeImmutable
    {
        return null === $value ? null : (new \DateTimeImmutable((string) $value));
    }
}
