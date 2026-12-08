<?php

declare(strict_types=1);

namespace App\Controller;

use App\Audit\AuditTrail;
use App\Core\Schedule\Scheduler;
use App\Core\Schedule\ScheduleRule;
use App\Shared\Enum\AuditAction;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Tâches automatiques (Administration › Serveur) : liste, état du
 * planificateur, réglages (activée, fréquence, options), exécution demandée,
 * journal. Réservé à `manage_maintenance` du pseudo-module `system`.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/system/schedule', name: 'system_schedule_')]
class ScheduleController extends AbstractController
{
    private const NAME = '[a-z][a-z_]*\.[a-z][a-z_]*';

    /** Le planificateur passe chaque minute : au-delà de 3 minutes sans signe de vie, il est arrêté. */
    private const ALIVE_SECONDS = 180;

    #[Route(path: '', name: 'list', methods: ['GET'])]
    public function list(Request $request, Scheduler $scheduler, Connection $db): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');
        $t = $this->getTranslator();
        $locale = $request->getLocale();
        $installed = array_flip($db->fetchFirstColumn('SELECT code FROM modules WHERE installed = true'));
        $last = [];
        foreach ($db->fetchAllAssociative('SELECT DISTINCT ON (job) * FROM scheduled_job_runs ORDER BY job, started_at DESC, id DESC') as $run) {
            $last[$run['job']] = $run;
        }
        $jobs = [];
        foreach ($scheduler->states() as $name => $state) {
            $job = $scheduler->job($name);
            $options = [];
            foreach ($job->options() as $key => $spec) {
                $options[] = ['name' => $key, 'label' => $t->trans('job.'.$name.'.option.'.$key, [], 'schedule', $locale), 'value' => $state['options'][$key], 'min' => $spec['min'], 'max' => $spec['max']];
            }
            $jobs[] = [
                'name' => $name,
                'label' => $t->trans('job.'.$name.'.label', [], 'schedule', $locale),
                'help' => $t->trans('job.'.$name.'.help', [], 'schedule', $locale),
                'module' => $job->module(),
                'available' => null === $job->module() || isset($installed[$job->module()]),
                'enabled' => $state['enabled'],
                'rule' => $state['rule'],
                'defaultRule' => $job->defaultRule(),
                'options' => $options,
                'nextRunAt' => $state['nextRunAt']?->format(\DATE_ATOM),
                'lastRunAt' => $state['lastRunAt']?->format(\DATE_ATOM),
                'lastStatus' => $state['lastStatus'],
                'lastMessage' => isset($last[$name]) ? $this->message($last[$name], $locale) : null,
                'runCount' => $state['runCount'],
                'failCount' => $state['failCount'],
                'requested' => $state['requested'],
            ];
        }
        $beat = $scheduler->heartbeat();

        return $this->json([
            'heartbeat' => $beat?->format(\DATE_ATOM),
            'alive' => null !== $beat && (time() - $beat->getTimestamp()) <= self::ALIVE_SECONDS,
            'timezone' => date_default_timezone_get(),
            'jobs' => $jobs,
        ]);
    }

    #[Route(path: '/runs', name: 'runs', methods: ['GET'])]
    public function runs(Request $request, Scheduler $scheduler): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');
        $job = $request->query->get('job');
        if (null !== $job && null === $scheduler->job((string) $job)) {
            return $this->refuse('job', 'job.unknown', 404);
        }
        $locale = $request->getLocale();
        $rows = array_map(fn (array $run) => [
            'id' => (int) $run['id'],
            'job' => $run['job'],
            'label' => $this->getTranslator()->trans('job.'.$run['job'].'.label', [], 'schedule', $locale),
            'startedAt' => (new \DateTimeImmutable($run['started_at']))->format(\DATE_ATOM),
            'finishedAt' => null !== $run['finished_at'] ? (new \DateTimeImmutable($run['finished_at']))->format(\DATE_ATOM) : null,
            'status' => $run['status'],
            'trigger' => $run['run_trigger'],
            'message' => $this->message($run, $locale),
        ], $scheduler->runs(null !== $job ? (string) $job : null, (int) $request->query->get('limit', 50)));

        return $this->json(['data' => $rows]);
    }

    #[Route(path: '/{name}', name: 'update', requirements: ['name' => self::NAME], methods: ['PUT', 'PATCH'])]
    public function update(string $name, Request $request, Scheduler $scheduler, AuditTrail $audit, Connection $db): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');
        if (null === $scheduler->job($name)) {
            return $this->refuse('job', 'job.unknown', 404);
        }
        $data = json_decode((string) $request->getContent(), true) ?: [];
        $rule = isset($data['rule']) ? (string) $data['rule'] : null;
        if (null !== $rule && !ScheduleRule::isValid($rule)) {
            return $this->refuse('rule', 'rule.invalid');
        }
        try {
            $scheduler->configure($name, isset($data['enabled']) ? (bool) $data['enabled'] : null, $rule, isset($data['options']) && is_array($data['options']) ? $data['options'] : null);
        } catch (\InvalidArgumentException $e) {
            return $this->refuse('options', $e->getMessage());
        }
        $audit->record(AuditAction::MAINTENANCE->value, 'schedule', $name, $this->getTranslator()->trans('job.'.$name.'.label', [], 'schedule'), ['settings' => [null, array_intersect_key($data, ['enabled' => 1, 'rule' => 1, 'options' => 1])]]);

        return $this->list($request, $scheduler, $db);
    }

    /** Exécution demandée : le planificateur la joue à son prochain passage (dans la minute). */
    #[Route(path: '/{name}/run', name: 'run', requirements: ['name' => self::NAME], methods: ['POST'])]
    public function run(string $name, Scheduler $scheduler, AuditTrail $audit): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_maintenance', 'system');
        if (null === $scheduler->job($name)) {
            return $this->refuse('job', 'job.unknown', 404);
        }
        $scheduler->requestRun($name);
        $audit->record(AuditAction::MAINTENANCE->value, 'schedule', $name, $this->getTranslator()->trans('job.'.$name.'.label', [], 'schedule'));

        return $this->json(['requested' => true], Response::HTTP_ACCEPTED);
    }

    /** @param array<string, mixed> $run */
    private function message(array $run, string $locale): ?string
    {
        if ('running' === $run['status']) {
            return null;
        }
        if (null === $run['message_key']) {
            return null;
        }
        $text = $this->getTranslator()->trans((string) $run['message_key'], json_decode((string) $run['message_params'], true) ?: [], 'schedule', $locale);

        return 'error' === $run['status'] && $run['error'] ? $text.' '.mb_substr((string) $run['error'], 0, 300) : $text;
    }

    private function refuse(string $field, string $key, int $status = Response::HTTP_BAD_REQUEST): JsonResponse
    {
        $message = $this->getTranslator()->trans($key, [], 'schedule');

        return $this->json(['title' => $message, 'violations' => [$field => [$message]]], $status);
    }
}
