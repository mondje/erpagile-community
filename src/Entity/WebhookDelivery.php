<?php

declare(strict_types=1);

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * One event to deliver to a webhook, and its attempts (WebhookDispatcher):
 * pending → delivered | failed. Rows are written by DBAL during the flush that
 * caused the event; this entity gives the schema and the readings.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity(readOnly: true)]
#[ORM\Table(name: 'webhook_deliveries')]
#[ORM\Index(name: 'idx_webhook_deliveries_due', columns: ['status', 'next_attempt_at'])]
#[ORM\Index(name: 'idx_webhook_deliveries_webhook', columns: ['webhook_id', 'created_at'])]
class WebhookDelivery
{
    use Identifiable;

    #[ORM\ManyToOne(targetEntity: Webhook::class)]
    #[ORM\JoinColumn(name: 'webhook_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Webhook $webhook;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $event;

    /** @var array<string, mixed> */
    #[ORM\Column(type: Types::JSON)]
    private array $payload = [];

    #[ORM\Column(type: Types::STRING, length: 12)]
    private string $status = 'pending';

    #[ORM\Column(type: Types::INTEGER, options: ['default' => 0])]
    private int $attempts = 0;

    #[ORM\Column(name: 'next_attempt_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $nextAttemptAt = null;

    #[ORM\Column(name: 'response_code', type: Types::INTEGER, nullable: true)]
    private ?int $responseCode = null;

    #[ORM\Column(name: 'error', type: Types::STRING, length: 500, nullable: true)]
    private ?string $error = null;

    #[ORM\Column(name: 'delivered_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deliveredAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    private function __construct()
    {
    }
}
