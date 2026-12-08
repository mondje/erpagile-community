<?php

declare(strict_types=1);

namespace App\Entity;

use App\Shared\Behavior\Identifiable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Notification d'un utilisateur (centre de notifications de la barre du haut) :
 * clé de texte et paramètres traduits à la lecture, dans la langue de l'écran ;
 * lien vers l'écran concerné ; lue ou non.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'notifications')]
#[ORM\Index(name: 'idx_notifications_user', columns: ['user_id', 'read_at', 'created_at'])]
class Notification
{
    use Identifiable;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    private User $user;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'actor_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    private ?User $actor = null;

    #[ORM\ManyToOne(targetEntity: Company::class)]
    #[ORM\JoinColumn(name: 'company_id', referencedColumnName: 'id', nullable: true, onDelete: 'CASCADE')]
    private ?Company $company = null;

    /** Nature (mention, activity, portal, scheduler…) : icône à l'écran. */
    #[ORM\Column(name: 'kind', type: Types::STRING, length: 40)]
    private string $kind;

    /** Clé du domaine `notifications`. */
    #[ORM\Column(name: 'message_key', type: Types::STRING, length: 120)]
    private string $messageKey;

    /** @var array<string, mixed> */
    #[ORM\Column(name: 'params', type: Types::JSON)]
    private array $params = [];

    #[ORM\Column(name: 'route', type: Types::STRING, length: 255, nullable: true)]
    private ?string $route = null;

    #[ORM\Column(name: 'read_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $readAt = null;

    #[ORM\Column(name: 'created_at', type: Types::DATETIME_IMMUTABLE)]
    private \DateTimeImmutable $createdAt;

    /** @param array<string, mixed> $params */
    public function __construct(User $user, string $kind, string $messageKey, array $params = [], ?string $route = null, ?User $actor = null, ?Company $company = null)
    {
        $this->user = $user;
        $this->kind = $kind;
        $this->messageKey = $messageKey;
        $this->params = $params;
        $this->route = $route;
        $this->actor = $actor;
        $this->company = $company;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getActor(): ?User
    {
        return $this->actor;
    }

    public function getCompany(): ?Company
    {
        return $this->company;
    }

    public function getKind(): string
    {
        return $this->kind;
    }

    public function getMessageKey(): string
    {
        return $this->messageKey;
    }

    /** @return array<string, mixed> */
    public function getParams(): array
    {
        return $this->params;
    }

    public function getRoute(): ?string
    {
        return $this->route;
    }

    public function getReadAt(): ?\DateTimeImmutable
    {
        return $this->readAt;
    }

    public function markRead(): void
    {
        $this->readAt ??= new \DateTimeImmutable();
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
