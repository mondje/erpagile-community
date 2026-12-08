<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Entity;

use App\Entity\User;
use App\Shared\Behavior\Identifiable;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Choix d'une personne dans un sondage.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'dsc_poll_votes')]
#[ORM\UniqueConstraint(name: 'uniq_dsc_poll_vote', columns: ['poll_id', 'user_id', 'option_index'])]
class PollVote
{
    use Identifiable;

    #[ORM\ManyToOne(targetEntity: Poll::class, inversedBy: 'votes')]
    #[ORM\JoinColumn(name: 'poll_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected Poll $poll;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected User $user;

    #[ORM\Column(name: 'option_index', type: Types::SMALLINT)]
    protected int $optionIndex;

    public function __construct(Poll $poll, User $user, int $optionIndex)
    {
        $this->poll = $poll;
        $this->user = $user;
        $this->optionIndex = $optionIndex;
    }

    public function getPoll(): Poll
    {
        return $this->poll;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getOptionIndex(): int
    {
        return $this->optionIndex;
    }
}
