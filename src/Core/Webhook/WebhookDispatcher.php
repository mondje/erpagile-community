<?php

declare(strict_types=1);

namespace App\Core\Webhook;

use App\Core\Notification\Notifier;
use App\Entity\Company;
use App\Entity\Webhook;
use App\Security\TwoFactor\SecretBox;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Webhook deliveries: queued during the flush that caused them (DBAL rows,
 * webhook_deliveries), sent once the response has gone (kernel/console
 * terminate), retried by the scheduled job `webhooks.deliver`.
 *
 * Request: POST JSON {id, event, createdAt, company, data}, headers
 * X-ERPAgile-Event, X-ERPAgile-Delivery and X-ERPAgile-Signature
 * "t=<timestamp>,v1=<hex HMAC-SHA256 of "<timestamp>.<body>" with the secret>".
 * Any 2xx is a success; otherwise retried after 1 min, 5 min, 30 min, 2 h,
 * 6 h, 12 h, 24 h, then failed. Webhook::MAX_FAILURES failed deliveries in a
 * row switch the webhook off and tell the administrators.
 */
final class WebhookDispatcher implements EventSubscriberInterface
{
    /** Delay before each retry, in seconds; one more failure after the last = failed. */
    public const RETRY_DELAYS = [60, 300, 1800, 7200, 21600, 43200, 86400];
    private const TIMEOUT = 10;
    private const KEEP_DAYS = 30;

    /** @var list<string> deliveries queued during this request */
    private array $fresh = [];
    private ?bool $hasWebhooks = null;
    private int $checkedAt = 0;
    /** @var array<string, list<array{id: string, events: list<string>}>> */
    private array $byCompany = [];

    public function __construct(
        private readonly Connection $db,
        private readonly HttpClientInterface $http,
        private readonly SecretBox $box,
        private readonly EntityManagerInterface $em,
        private readonly Notifier $notifier,
        private readonly LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::TERMINATE => 'deliverFresh', ConsoleEvents::TERMINATE => 'deliverFresh'];
    }

    /** At least one webhook is on (checked again every minute in long processes). */
    public function hasWebhooks(): bool
    {
        if (null === $this->hasWebhooks || $this->checkedAt < time() - 60) {
            try {
                $this->hasWebhooks = false !== $this->db->fetchOne('SELECT 1 FROM webhooks WHERE enabled = true LIMIT 1');
            } catch (\Throwable) {
                $this->hasWebhooks = false; // table not there yet (before migrations)
            }
            $this->checkedAt = time();
            $this->byCompany = [];
        }

        return $this->hasWebhooks;
    }

    /** Forget what is known of the webhooks (after one is created, changed or deleted). */
    public function reset(): void
    {
        $this->hasWebhooks = null;
        $this->byCompany = [];
    }

    /**
     * @param array<string, mixed> $data
     *
     * @return list<string> deliveries queued
     */
    public function queue(string $companyId, string $event, array $data, ?string $onlyWebhook = null): array
    {
        $this->byCompany[$companyId] ??= array_map(
            static fn (array $row) => ['id' => (string) $row['id'], 'events' => json_decode((string) $row['events'], true) ?: []],
            $this->db->fetchAllAssociative('SELECT id, events FROM webhooks WHERE enabled = true AND company_id = ?', [$companyId]),
        );
        $now = new \DateTimeImmutable();
        $queued = [];
        foreach ($this->byCompany[$companyId] as $webhook) {
            if (null !== $onlyWebhook ? $webhook['id'] !== $onlyWebhook : !self::matches($webhook['events'], $event)) {
                continue;
            }
            $id = Uuid::v4()->toRfc4122();
            $payload = ['id' => $id, 'event' => $event, 'createdAt' => $now->format(\DATE_ATOM), 'company' => ['id' => $companyId], 'data' => $data];
            $this->db->insert('webhook_deliveries', [
                'id' => $id, 'webhook_id' => $webhook['id'], 'event' => $event, 'payload' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'status' => 'pending', 'attempts' => 0, 'next_attempt_at' => $now->format('Y-m-d H:i:s'), 'created_at' => $now->format('Y-m-d H:i:s'),
            ]);
            $this->fresh[] = $queued[] = $id;
        }

        return $queued;
    }

    /** @param list<string> $patterns */
    public static function matches(array $patterns, string $event): bool
    {
        foreach ($patterns as $pattern) {
            if ('*' === $pattern || $pattern === $event || fnmatch($pattern, $event)) {
                return true;
            }
        }

        return false;
    }

    /** Sends what this request queued, after the response has gone. */
    public function deliverFresh(): void
    {
        if ([] === $this->fresh) {
            return;
        }
        $ids = $this->fresh;
        $this->fresh = [];
        $this->deliver(50, $ids);
    }

    /**
     * Sends the deliveries that are due (or the given ones).
     *
     * @param list<string>|null $ids
     *
     * @return array{delivered: int, retried: int, failed: int}
     */
    public function deliver(int $limit = 200, ?array $ids = null, ?\DateTimeImmutable $now = null): array
    {
        $now ??= new \DateTimeImmutable();
        $sql = 'SELECT d.id, d.event, d.payload, d.attempts, w.id AS webhook_id, w.url, w.secret, w.enabled, w.company_id, w.name
                FROM webhook_deliveries d JOIN webhooks w ON w.id = d.webhook_id WHERE d.status = ?';
        $params = ['pending'];
        if (null !== $ids) {
            if ([] === $ids) {
                return ['delivered' => 0, 'retried' => 0, 'failed' => 0];
            }
            $sql .= ' AND d.id IN ('.implode(',', array_fill(0, count($ids), '?')).')';
            $params = [...$params, ...$ids];
        } else {
            $sql .= ' AND d.next_attempt_at <= ?';
            $params[] = $now->format('Y-m-d H:i:s');
        }
        $rows = $this->db->fetchAllAssociative($sql.' ORDER BY d.created_at LIMIT '.max(1, $limit), $params);

        $count = ['delivered' => 0, 'retried' => 0, 'failed' => 0];
        foreach ($rows as $row) {
            ++$count[$this->attempt($row, $now)];
        }

        return $count;
    }

    /** @param array<string, mixed> $row */
    private function attempt(array $row, \DateTimeImmutable $now): string
    {
        if (!$row['enabled']) {
            $this->db->update('webhook_deliveries', ['status' => 'failed', 'error' => 'webhook disabled', 'next_attempt_at' => null], ['id' => $row['id']]);

            return 'failed';
        }
        $body = (string) $row['payload'];
        $code = null;
        $error = null;
        try {
            $secret = $this->box->open((string) $row['secret']) ?? throw new \RuntimeException('secret unreadable');
            $timestamp = $now->getTimestamp();
            $response = $this->http->request('POST', (string) $row['url'], [
                'body' => $body,
                'timeout' => self::TIMEOUT,
                'max_duration' => self::TIMEOUT * 2,
                'max_redirects' => 0,
                'headers' => [
                    'Content-Type' => 'application/json',
                    'User-Agent' => 'ERPAgile-Webhook/1',
                    'X-ERPAgile-Event' => (string) $row['event'],
                    'X-ERPAgile-Delivery' => (string) $row['id'],
                    'X-ERPAgile-Signature' => 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret),
                ],
            ]);
            $code = $response->getStatusCode();
            if ($code < 200 || $code >= 300) {
                $error = mb_substr(trim($response->getContent(false)), 0, 300) ?: 'HTTP '.$code;
            }
        } catch (\Throwable $e) {
            $error = mb_substr($e->getMessage(), 0, 300);
        }

        $attempts = (int) $row['attempts'] + 1;
        $success = null === $error;
        $final = $success || $attempts > count(self::RETRY_DELAYS);
        $this->db->update('webhook_deliveries', [
            'status' => $success ? 'delivered' : ($final ? 'failed' : 'pending'),
            'attempts' => $attempts,
            'response_code' => $code,
            'error' => $error,
            'delivered_at' => $success ? $now->format('Y-m-d H:i:s') : null,
            'next_attempt_at' => $final ? null : $now->modify('+'.self::RETRY_DELAYS[$attempts - 1].' seconds')->format('Y-m-d H:i:s'),
        ], ['id' => $row['id']]);
        if ($final) {
            $this->recordOutcome($row, $success, $now);
        }

        return $success ? 'delivered' : ($final ? 'failed' : 'retried');
    }

    /** @param array<string, mixed> $row */
    private function recordOutcome(array $row, bool $success, \DateTimeImmutable $now): void
    {
        $at = $now->format('Y-m-d H:i:s');
        if ($success) {
            $this->db->executeStatement('UPDATE webhooks SET failure_count = 0, last_delivery_at = ? WHERE id = ?', [$at, $row['webhook_id']]);

            return;
        }
        $this->db->executeStatement('UPDATE webhooks SET failure_count = failure_count + 1, last_delivery_at = ? WHERE id = ?', [$at, $row['webhook_id']]);
        $off = $this->db->executeStatement('UPDATE webhooks SET enabled = false WHERE id = ? AND enabled = true AND failure_count >= ?', [$row['webhook_id'], Webhook::MAX_FAILURES]);
        if ($off > 0) {
            $this->reset();
            $this->logger->warning('Webhook switched off after repeated failures', ['webhook' => $row['webhook_id']]);
            try {
                $owner = $this->em->find(Company::class, $row['company_id']);
                $this->notifier->notify($this->notifier->admins($owner), 'webhook', 'webhook.disabled', ['%name%' => (string) $row['name']], '/admin/api?tab=webhooks', null, $owner);
            } catch (\Throwable $e) {
                $this->logger->error('Webhook: administrators not told', ['error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Test from the screen: one `webhook.ping` sent at once, never retried.
     *
     * @return array{status: string, responseCode: int|null, error: string|null}
     */
    public function ping(string $companyId, string $webhookId): array
    {
        $ids = $this->queue($companyId, WebhookEvents::PING, ['message' => 'ping'], $webhookId);
        $this->fresh = array_values(array_diff($this->fresh, $ids));
        if ([] === $ids) {
            return ['status' => 'failed', 'responseCode' => null, 'error' => 'webhook disabled'];
        }
        $this->deliver(1, $ids);
        // A failed test is not retried and does not count towards switching the webhook off.
        $this->db->executeStatement("UPDATE webhook_deliveries SET status = 'failed', next_attempt_at = NULL WHERE id = ? AND status = 'pending'", [$ids[0]]);
        $row = $this->db->fetchAssociative('SELECT status, response_code, error FROM webhook_deliveries WHERE id = ?', [$ids[0]]) ?: [];

        return ['status' => (string) ($row['status'] ?? 'failed'), 'responseCode' => isset($row['response_code']) ? (int) $row['response_code'] : null, 'error' => $row['error'] ?? null];
    }

    /** Old deliveries removed (delivered or failed, older than 30 days). */
    public function purge(\DateTimeImmutable $now): int
    {
        return (int) $this->db->executeStatement("DELETE FROM webhook_deliveries WHERE status <> 'pending' AND created_at < ?", [$now->modify('-'.self::KEEP_DAYS.' days')->format('Y-m-d H:i:s')]);
    }
}
