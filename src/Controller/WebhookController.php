<?php

declare(strict_types=1);

namespace App\Controller;

use App\Audit\AuditTrail;
use App\Core\Webhook\WebhookDispatcher;
use App\Core\Webhook\WebhookEvents;
use App\Entity\Module;
use App\Entity\Webhook;
use App\Routing\RouteRequirements;
use App\Security\TwoFactor\SecretBox;
use App\Shared\Enum\AuditAction;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Webhooks of the active company (Administration › Intégrations): the ERP
 * posts a signed JSON event to the URL each time a record is created,
 * changed or deleted. The secret is shown once, at creation or rotation.
 */
#[Route(path: '/api/system/webhooks', name: 'system_webhooks_')]
class WebhookController extends AbstractController
{
    #[Route(path: '', name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $company = $this->resolveCompanyOrThrow($request, $em);
        $hooks = $em->getRepository(Webhook::class)->findBy(['company' => $company], ['createdAt' => 'ASC']);

        return $this->json(['data' => array_map(fn (Webhook $hook) => $this->present($hook), $hooks)]);
    }

    /** Events that can be chosen, by installed module. */
    #[Route(path: '/events', name: 'events', methods: ['GET'])]
    public function events(WebhookEvents $events, EntityManagerInterface $em): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $installed = [];
        foreach ($em->getRepository(Module::class)->findBy(['installed' => true]) as $module) {
            $installed[$module->getCode()] = $module->getName();
        }
        $out = [];
        foreach ($events->catalog() as $code => $list) {
            if (isset($installed[$code])) {
                $out[] = ['module' => $code, 'name' => $installed[$code], 'events' => $list];
            }
        }
        usort($out, static fn (array $a, array $b) => strcmp($a['name'], $b['name']));

        return $this->json(['modules' => $out, 'ping' => WebhookEvents::PING]);
    }

    #[Route(path: '', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em, SecretBox $box, AuditTrail $audit): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $company = $this->resolveCompanyOrThrow($request, $em);
        $data = json_decode($request->getContent(), true) ?: [];
        if (null !== $error = $this->check($data)) {
            return $error;
        }
        $secret = self::newSecret();
        $hook = new Webhook($company, trim((string) $data['name']), trim((string) $data['url']), $this->eventList($data), $box->seal($secret), $this->getUserOrThrow());
        $em->persist($hook);
        $em->flush();
        $audit->record(AuditAction::MAINTENANCE->value, 'webhook', $hook->getId(), $hook->getName(), ['url' => [null, $hook->getUrl()]]);

        return $this->json(['secret' => $secret] + $this->present($hook), 201);
    }

    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH'], requirements: ['id' => RouteRequirements::UUID])]
    public function update(string $id, Request $request, EntityManagerInterface $em, AuditTrail $audit): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $hook = $this->find($id, $request, $em);
        $data = (json_decode($request->getContent(), true) ?: []) + ['name' => $hook->getName(), 'url' => $hook->getUrl(), 'events' => $hook->getEvents(), 'enabled' => $hook->isEnabled()];
        if (null !== $error = $this->check($data)) {
            return $error;
        }
        $before = [$hook->getUrl(), $hook->isEnabled()];
        $hook->update(trim((string) $data['name']), trim((string) $data['url']), $this->eventList($data), (bool) $data['enabled']);
        $em->flush();
        $audit->record(AuditAction::MAINTENANCE->value, 'webhook', $hook->getId(), $hook->getName(), ['url' => [$before[0], $hook->getUrl()], 'enabled' => [$before[1], $hook->isEnabled()]]);

        return $this->json($this->present($hook));
    }

    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'], requirements: ['id' => RouteRequirements::UUID])]
    public function delete(string $id, Request $request, EntityManagerInterface $em, AuditTrail $audit): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $hook = $this->find($id, $request, $em);
        $audit->record(AuditAction::MAINTENANCE->value, 'webhook', $hook->getId(), $hook->getName(), ['deleted' => [null, true]]);
        $em->remove($hook);
        $em->flush();

        return $this->json(null, 204);
    }

    /** New secret: the old one stops working at once. */
    #[Route(path: '/{id}/rotate-secret', name: 'rotate', methods: ['POST'], requirements: ['id' => RouteRequirements::UUID])]
    public function rotate(string $id, Request $request, EntityManagerInterface $em, SecretBox $box, AuditTrail $audit): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $hook = $this->find($id, $request, $em);
        $secret = self::newSecret();
        $hook->setSealedSecret($box->seal($secret));
        $em->flush();
        $audit->record(AuditAction::MAINTENANCE->value, 'webhook', $hook->getId(), $hook->getName(), ['secret' => [null, '•••']]);

        return $this->json(['secret' => $secret] + $this->present($hook));
    }

    /** Sends a `webhook.ping` now and gives the answer of the receiver. */
    #[Route(path: '/{id}/test', name: 'test', methods: ['POST'], requirements: ['id' => RouteRequirements::UUID])]
    public function test(string $id, Request $request, EntityManagerInterface $em, WebhookDispatcher $dispatcher): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $hook = $this->find($id, $request, $em);
        if (!$hook->isEnabled()) {
            return $this->json(['error' => $this->getTranslator()->trans('webhook.disabled_test', [], 'validators')], 422);
        }
        $result = $dispatcher->ping((string) $hook->getCompany()->getId(), (string) $hook->getId());

        return $this->json($result + ['ok' => 'delivered' === $result['status']]);
    }

    /** Last deliveries (30 days are kept). */
    #[Route(path: '/{id}/deliveries', name: 'deliveries', methods: ['GET'], requirements: ['id' => RouteRequirements::UUID])]
    public function deliveries(string $id, Request $request, EntityManagerInterface $em, Connection $db): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $hook = $this->find($id, $request, $em);
        $status = (string) $request->query->get('status', '');
        $sql = 'SELECT id, event, status, attempts, response_code, error, next_attempt_at, delivered_at, created_at, payload FROM webhook_deliveries WHERE webhook_id = ?';
        $params = [$hook->getId()];
        if (in_array($status, ['pending', 'delivered', 'failed'], true)) {
            $sql .= ' AND status = ?';
            $params[] = $status;
        }
        $limit = max(1, min(200, (int) $request->query->get('limit', 50)));
        $rows = $db->fetchAllAssociative($sql.' ORDER BY created_at DESC LIMIT '.$limit, $params);
        $date = static fn ($v) => null === $v ? null : (new \DateTimeImmutable((string) $v))->format(\DATE_ATOM);

        return $this->json(['data' => array_map(static fn (array $r) => [
            'id' => $r['id'],
            'event' => $r['event'],
            'status' => $r['status'],
            'attempts' => (int) $r['attempts'],
            'responseCode' => null === $r['response_code'] ? null : (int) $r['response_code'],
            'error' => $r['error'],
            'nextAttemptAt' => $date($r['next_attempt_at']),
            'deliveredAt' => $date($r['delivered_at']),
            'createdAt' => $date($r['created_at']),
            'payload' => json_decode((string) $r['payload'], true),
        ], $rows)]);
    }

    /** Sends a failed delivery again (once). */
    #[Route(path: '/deliveries/{id}/retry', name: 'retry', methods: ['POST'], requirements: ['id' => RouteRequirements::UUID])]
    public function retry(string $id, Request $request, EntityManagerInterface $em, Connection $db, WebhookDispatcher $dispatcher): JsonResponse
    {
        $this->denyAccessUnlessGranted('manage_integrations', 'system');
        $webhookId = $db->fetchOne('SELECT webhook_id FROM webhook_deliveries WHERE id = ?', [$id]);
        if (false === $webhookId) {
            throw $this->createNotFoundException();
        }
        $hook = $this->find((string) $webhookId, $request, $em);
        if (!$hook->isEnabled()) {
            return $this->json(['error' => $this->getTranslator()->trans('webhook.disabled_test', [], 'validators')], 422);
        }
        $db->executeStatement("UPDATE webhook_deliveries SET status = 'pending', attempts = 0, next_attempt_at = ? WHERE id = ? AND status = 'failed'", [(new \DateTimeImmutable())->format('Y-m-d H:i:s'), $id]);
        $dispatcher->deliver(1, [$id]);
        $status = (string) $db->fetchOne('SELECT status FROM webhook_deliveries WHERE id = ?', [$id]);

        return $this->json(['status' => $status, 'ok' => 'delivered' === $status]);
    }

    private function find(string $id, Request $request, EntityManagerInterface $em): Webhook
    {
        $hook = $em->find(Webhook::class, $id);
        $company = $this->resolveCompanyOrThrow($request, $em);
        if (!$hook instanceof Webhook || $hook->getCompany()->getId() !== $company->getId()) {
            throw $this->createNotFoundException();
        }

        return $hook;
    }

    /** @param array<string, mixed> $data */
    private function check(array $data): ?JsonResponse
    {
        $t = $this->getTranslator();
        $violations = [];
        $name = trim((string) ($data['name'] ?? ''));
        if ('' === $name || mb_strlen($name) > 120) {
            $violations['name'] = [$t->trans('webhook.name_required', [], 'validators')];
        }
        if (null !== $urlError = self::urlError(trim((string) ($data['url'] ?? '')))) {
            $violations['url'] = [$t->trans($urlError, [], 'validators')];
        }
        $events = $this->eventList($data);
        if ([] === $events) {
            $violations['events'] = [$t->trans('webhook.events_required', [], 'validators')];
        }
        foreach ($events as $event) {
            if ('*' !== $event && !preg_match('/^[a-z0-9_]+(\.[a-z0-9_*]+){0,2}$/', $event)) {
                $violations['events'] = [$t->trans('webhook.event_invalid', ['{{ event }}' => $event], 'validators')];
                break;
            }
        }
        if ([] === $violations) {
            return null;
        }

        return $this->json(['title' => $t->trans('http_error.bad_request', [], 'errors'), 'violations' => $violations], 400);
    }

    /**
     * HTTPS, or plain HTTP towards this machine or the local network
     * (on-premise receivers); never credentials in the address.
     */
    public static function urlError(string $url): ?string
    {
        if ('' === $url || mb_strlen($url) > 500) {
            return 'webhook.url_required';
        }
        $parts = parse_url($url);
        if (false === $parts || !isset($parts['scheme'], $parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return 'webhook.url_invalid';
        }
        $scheme = strtolower($parts['scheme']);
        if ('https' === $scheme) {
            return null;
        }
        if ('http' !== $scheme) {
            return 'webhook.url_invalid';
        }
        $host = strtolower(trim($parts['host'], '[]'));
        if ('localhost' === $host || str_ends_with($host, '.local') || str_ends_with($host, '.lan')) {
            return null;
        }
        if (false !== filter_var($host, FILTER_VALIDATE_IP) && false === filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return null;
        }

        return 'webhook.url_https';
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<string>
     */
    private function eventList(array $data): array
    {
        $events = is_array($data['events'] ?? null) ? $data['events'] : [];

        return array_values(array_unique(array_filter(array_map(static fn ($e) => is_string($e) ? trim($e) : '', $events), static fn (string $e) => '' !== $e)));
    }

    private static function newSecret(): string
    {
        return 'whsec_'.rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
    }

    /** @return array<string, mixed> */
    private function present(Webhook $hook): array
    {
        return [
            'id' => $hook->getId(),
            'name' => $hook->getName(),
            'url' => $hook->getUrl(),
            'events' => $hook->getEvents(),
            'enabled' => $hook->isEnabled(),
            'failureCount' => $hook->getFailureCount(),
            'maxFailures' => Webhook::MAX_FAILURES,
            'lastDeliveryAt' => $hook->getLastDeliveryAt()?->format(\DATE_ATOM),
            'createdAt' => $hook->getCreatedAt()->format(\DATE_ATOM),
        ];
    }
}
