<?php

declare(strict_types=1);

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Webhook: an address told of what happens in a company (record created,
 * changed, deleted), by a signed POST (WebhookDispatcher). Events chosen by
 * name, with wildcards (`crm.*`, `*.invoice.created`, `*`).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'webhooks')]
class Webhook
{
    use Identifiable;

    /** Consecutive failed deliveries after which the webhook is switched off (administrators told). */
    public const MAX_FAILURES = 10;

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(name: 'company_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private Company $company;

    #[ORM\Column(type: Types::STRING, length: 120)]
    private string $name;

    #[ORM\Column(type: Types::STRING, length: 500)]
    private string $url;

    /** @var list<string> */
    #[ORM\Column(type: Types::JSON)]
    private array $events;

    /** Signing secret (whsec_…), sealed (SecretBox): it must be read again to sign. */
    #[ORM\Column(name: 'secret', type: Types::TEXT)]
    private string $secret;

    #[ORM\Column(type: Types::BOOLEAN, options: ['default' => true])]
    private bool $enabled = true;

    #[ORM\Column(name: 'failure_count', type: Types::INTEGER, options: ['default' => 0])]
    private int $failureCount = 0;

    #[ORM\Column(name: 'last_delivery_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $lastDeliveryAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'created_by_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $createdBy;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @param list<string> $events */
    public function __construct(Company $company, string $name, string $url, array $events, string $sealedSecret, ?User $createdBy)
    {
        $this->company = $company;
        $this->createdBy = $createdBy;
        $this->createdAt = new \DateTimeImmutable();
        $this->secret = $sealedSecret;
        $this->update($name, $url, $events, true);
    }

    /** @param list<string> $events */
    public function update(string $name, string $url, array $events, bool $enabled): void
    {
        $this->name = $name;
        $this->url = $url;
        $this->events = array_values(array_unique($events));
        if ($enabled && !$this->enabled) {
            $this->failureCount = 0;
        }
        $this->enabled = $enabled;
    }

    public function setSealedSecret(string $sealed): void
    {
        $this->secret = $sealed;
    }

    /** Does the webhook listen to this event (`crm.customer.created`)? */
    public function listensTo(string $event): bool
    {
        foreach ($this->events as $pattern) {
            if ('*' === $pattern || $pattern === $event || fnmatch($pattern, $event)) {
                return true;
            }
        }

        return false;
    }

    /** Delivery result: a success resets the count, failures in a row end up switching it off. */
    public function recordDelivery(bool $success, \DateTimeImmutable $at): bool
    {
        $this->lastDeliveryAt = $at;
        $this->failureCount = $success ? 0 : $this->failureCount + 1;
        if (!$success && $this->failureCount >= self::MAX_FAILURES && $this->enabled) {
            $this->enabled = false;

            return true;
        }

        return false;
    }

    public function getCompany(): Company
    {
        return $this->company;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    /** @return list<string> */
    public function getEvents(): array
    {
        return $this->events;
    }

    public function getSealedSecret(): string
    {
        return $this->secret;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function getFailureCount(): int
    {
        return $this->failureCount;
    }

    public function getLastDeliveryAt(): ?\DateTimeImmutable
    {
        return $this->lastDeliveryAt;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
