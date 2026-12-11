<?php

declare(strict_types=1);

namespace App\Core\Schedule\Job;

use App\Core\Schedule\JobResult;
use App\Core\Schedule\ScheduledJob;
use App\Core\Webhook\WebhookDispatcher;

/**
 * Webhooks: sends again the deliveries whose retry is due, and removes
 * deliveries older than 30 days.
 */
final class WebhooksDeliverJob implements ScheduledJob
{
    public function __construct(private readonly WebhookDispatcher $dispatcher)
    {
    }

    public function name(): string
    {
        return 'webhooks.deliver';
    }

    public function module(): ?string
    {
        return null;
    }

    public function defaultRule(): string
    {
        return 'every:5';
    }

    public function enabledByDefault(): bool
    {
        return true;
    }

    public function options(): array
    {
        return [];
    }

    public function run(\DateTimeImmutable $now, array $options): JobResult
    {
        $count = $this->dispatcher->deliver(500, null, $now);
        $this->dispatcher->purge($now);
        $done = $count['delivered'] + $count['retried'] + $count['failed'];

        return JobResult::count($done, 'webhooks.sent', 'webhooks.nothing', ['%delivered%' => $count['delivered'], '%retried%' => $count['retried'], '%failed%' => $count['failed']]);
    }
}
