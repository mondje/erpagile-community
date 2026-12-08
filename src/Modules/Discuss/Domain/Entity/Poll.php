<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Entity;

use App\Shared\Behavior\Identifiable;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Sondage rapide porté par un message (question = corps du message) :
 * 2 à 10 choix, un seul ou plusieurs par personne, clos par son auteur.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'dsc_polls')]
class Poll
{
    use Identifiable;

    public const MIN_OPTIONS = 2;
    public const MAX_OPTIONS = 10;
    public const OPTION_MAX = 120;

    #[ORM\OneToOne(targetEntity: Message::class)]
    #[ORM\JoinColumn(name: 'message_id', referencedColumnName: 'id', nullable: false, unique: true, onDelete: 'CASCADE')]
    protected Message $message;

    /** @var list<string> */
    #[ORM\Column(name: 'options', type: Types::JSON)]
    protected array $options = [];

    #[ORM\Column(name: 'multiple', type: Types::BOOLEAN)]
    protected bool $multiple = false;

    #[ORM\Column(name: 'closed_at', type: Types::DATETIME_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $closedAt = null;

    /** @var Collection<int, PollVote> */
    #[ORM\OneToMany(targetEntity: PollVote::class, mappedBy: 'poll', cascade: ['persist', 'remove'], orphanRemoval: true)]
    protected Collection $votes;

    /** @param list<string> $options */
    public function __construct(Message $message, array $options, bool $multiple)
    {
        $this->message = $message;
        $this->options = array_values($options);
        $this->multiple = $multiple;
        $this->votes = new ArrayCollection();
    }

    public function getMessage(): Message
    {
        return $this->message;
    }

    /** @return list<string> */
    public function getOptions(): array
    {
        return $this->options;
    }

    public function isMultiple(): bool
    {
        return $this->multiple;
    }

    public function getClosedAt(): ?\DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function isClosed(): bool
    {
        return null !== $this->closedAt;
    }

    public function close(): self
    {
        $this->closedAt ??= new \DateTimeImmutable();

        return $this;
    }

    /** @return Collection<int, PollVote> */
    public function getVotes(): Collection
    {
        return $this->votes;
    }
}
