<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Domain\Entity;

use App\Entity\User;
use App\Modules\Agenda\Domain\Enum\AttendeeStatus;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Participant d'un événement et sa réponse. L'organisateur est participant
 * (réponse « accepté ») : l'événement figure aussi dans son agenda.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'agd_attendees')]
#[ORM\UniqueConstraint(name: 'uniq_agd_attendee', columns: ['event_id', 'user_id'])]
class Attendee
{
    use Identifiable;
    use TimestampableEntity;

    #[ORM\ManyToOne(targetEntity: Event::class, inversedBy: 'attendees')]
    #[ORM\JoinColumn(name: 'event_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected Event $event;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
    protected User $user;

    #[ORM\Column(name: 'status', type: Types::STRING, length: 20, enumType: AttendeeStatus::class)]
    protected AttendeeStatus $status = AttendeeStatus::NEEDS_ACTION;

    public function __construct(Event $event, User $user, AttendeeStatus $status = AttendeeStatus::NEEDS_ACTION)
    {
        $this->event = $event;
        $this->user = $user;
        $this->status = $status;
    }

    public function getEvent(): Event
    {
        return $this->event;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getStatus(): AttendeeStatus
    {
        return $this->status;
    }

    public function setStatus(AttendeeStatus $status): self
    {
        $this->status = $status;

        return $this;
    }
}
