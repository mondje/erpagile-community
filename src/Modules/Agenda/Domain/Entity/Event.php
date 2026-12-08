<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Domain\Entity;

use App\Entity\User;
use App\Modules\Agenda\Domain\Enum\AttendeeStatus;
use App\Modules\Agenda\Domain\Enum\Privacy;
use App\Modules\Agenda\Domain\Enum\Recurrence;
use App\Shared\Behavior\BlamableEntity;
use App\Shared\Behavior\Identifiable;
use App\Shared\Behavior\TimestampableEntity;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Événement de l'agenda partagé : réunion, rendez-vous, déplacement….
 *
 * - Heures enregistrées en UTC ; `timezone` (fuseau de l'organisateur) sert à
 *   répéter l'événement à la même heure locale.
 * - Journée entière : `startsAt` et `endsAt` = premier et dernier jour (minuit UTC), inclus.
 * - Répétition : `recurrence` tous les `recurrenceInterval`, jusqu'au
 *   `recurrenceUntil` inclus (sans fin si vide) ; `exceptions` = jours
 *   d'occurrences supprimées (AAAA-MM-JJ, heure locale).
 * - Fiche liée (facultative) : clé `module:ressource`, identifiant, libellé.
 *
 * Les événements appartiennent à l'installation, comme la discussion : on
 * invite des collègues de toutes les sociétés.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[ORM\Entity]
#[ORM\Table(name: 'agd_events')]
#[ORM\Index(name: 'idx_agd_event_period', columns: ['starts_at', 'ends_at'])]
class Event
{
    use Identifiable;
    use TimestampableEntity;
    use BlamableEntity;

    #[ORM\Column(name: 'title', type: Types::STRING, length: 160)]
    protected string $title = '';

    #[ORM\Column(name: 'description', type: Types::TEXT, nullable: true)]
    protected ?string $description = null;

    #[ORM\Column(name: 'location', type: Types::STRING, length: 200, nullable: true)]
    protected ?string $location = null;

    #[ORM\Column(name: 'video_url', type: Types::STRING, length: 255, nullable: true)]
    protected ?string $videoUrl = null;

    #[ORM\Column(name: 'starts_at', type: Types::DATETIME_IMMUTABLE)]
    protected \DateTimeImmutable $startsAt;

    #[ORM\Column(name: 'ends_at', type: Types::DATETIME_IMMUTABLE)]
    protected \DateTimeImmutable $endsAt;

    #[ORM\Column(name: 'all_day', type: Types::BOOLEAN)]
    protected bool $allDay = false;

    #[ORM\Column(name: 'timezone', type: Types::STRING, length: 64)]
    protected string $timezone = 'UTC';

    #[ORM\Column(name: 'privacy', type: Types::STRING, length: 20, enumType: Privacy::class)]
    protected Privacy $privacy = Privacy::PUBLIC;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(name: 'organizer_id', referencedColumnName: 'id', nullable: true, onDelete: 'SET NULL')]
    protected ?User $organizer = null;

    #[ORM\Column(name: 'recurrence', type: Types::STRING, length: 20, enumType: Recurrence::class)]
    protected Recurrence $recurrence = Recurrence::NONE;

    #[ORM\Column(name: 'recurrence_interval', type: Types::SMALLINT)]
    protected int $recurrenceInterval = 1;

    #[ORM\Column(name: 'recurrence_until', type: Types::DATE_IMMUTABLE, nullable: true)]
    protected ?\DateTimeImmutable $recurrenceUntil = null;

    /** @var list<string> */
    #[ORM\Column(name: 'exceptions', type: Types::JSON)]
    protected array $exceptions = [];

    #[ORM\Column(name: 'record_key', type: Types::STRING, length: 80, nullable: true)]
    protected ?string $recordKey = null;

    #[ORM\Column(name: 'record_id', type: Types::STRING, length: 36, nullable: true)]
    protected ?string $recordId = null;

    #[ORM\Column(name: 'record_label', type: Types::STRING, length: 255, nullable: true)]
    protected ?string $recordLabel = null;

    /** @var Collection<int, Attendee> */
    #[ORM\OneToMany(targetEntity: Attendee::class, mappedBy: 'event', cascade: ['persist', 'remove'], orphanRemoval: true)]
    protected Collection $attendees;

    public function __construct()
    {
        $this->attendees = new ArrayCollection();
        $this->startsAt = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
        $this->endsAt = $this->startsAt;
    }

    public function getTitle(): string
    {
        return $this->title;
    }

    public function setTitle(string $title): self
    {
        $this->title = $title;

        return $this;
    }

    public function getDescription(): ?string
    {
        return $this->description;
    }

    public function setDescription(?string $description): self
    {
        $this->description = $description;

        return $this;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function setLocation(?string $location): self
    {
        $this->location = $location;

        return $this;
    }

    public function getVideoUrl(): ?string
    {
        return $this->videoUrl;
    }

    public function setVideoUrl(?string $videoUrl): self
    {
        $this->videoUrl = $videoUrl;

        return $this;
    }

    /** Début en UTC (Doctrine relit l'heure sans fuseau : on la remet en UTC). */
    public function getStartsAt(): \DateTimeImmutable
    {
        return self::utc($this->startsAt);
    }

    public function getEndsAt(): \DateTimeImmutable
    {
        return self::utc($this->endsAt);
    }

    public function setPeriod(\DateTimeImmutable $start, \DateTimeImmutable $end): self
    {
        $this->startsAt = $start->setTimezone(new \DateTimeZone('UTC'));
        $this->endsAt = $end->setTimezone(new \DateTimeZone('UTC'));

        return $this;
    }

    public function isAllDay(): bool
    {
        return $this->allDay;
    }

    public function setAllDay(bool $allDay): self
    {
        $this->allDay = $allDay;

        return $this;
    }

    public function getTimezone(): string
    {
        return $this->timezone;
    }

    public function setTimezone(string $timezone): self
    {
        $this->timezone = $timezone;

        return $this;
    }

    public function getPrivacy(): Privacy
    {
        return $this->privacy;
    }

    public function setPrivacy(Privacy $privacy): self
    {
        $this->privacy = $privacy;

        return $this;
    }

    public function getOrganizer(): ?User
    {
        return $this->organizer;
    }

    public function setOrganizer(?User $organizer): self
    {
        $this->organizer = $organizer;

        return $this;
    }

    public function getRecurrence(): Recurrence
    {
        return $this->recurrence;
    }

    public function setRecurrence(Recurrence $recurrence, int $interval = 1, ?\DateTimeImmutable $until = null): self
    {
        $this->recurrence = $recurrence;
        $this->recurrenceInterval = max(1, $interval);
        $this->recurrenceUntil = Recurrence::NONE === $recurrence ? null : $until;
        if (Recurrence::NONE === $recurrence) {
            $this->exceptions = [];
        }

        return $this;
    }

    public function getRecurrenceInterval(): int
    {
        return $this->recurrenceInterval;
    }

    public function getRecurrenceUntil(): ?\DateTimeImmutable
    {
        return $this->recurrenceUntil;
    }

    /** @return list<string> */
    public function getExceptions(): array
    {
        return $this->exceptions;
    }

    public function addException(string $day): self
    {
        if (!in_array($day, $this->exceptions, true)) {
            $this->exceptions[] = $day;
            sort($this->exceptions);
        }

        return $this;
    }

    public function getRecordKey(): ?string
    {
        return $this->recordKey;
    }

    public function getRecordId(): ?string
    {
        return $this->recordId;
    }

    public function getRecordLabel(): ?string
    {
        return $this->recordLabel;
    }

    public function setRecord(?string $key, ?string $id, ?string $label): self
    {
        $this->recordKey = $key;
        $this->recordId = null === $key ? null : $id;
        $this->recordLabel = null === $key || null === $label ? null : mb_substr($label, 0, 255);

        return $this;
    }

    /** @return Collection<int, Attendee> */
    public function getAttendees(): Collection
    {
        return $this->attendees;
    }

    public function attendee(User $user): ?Attendee
    {
        foreach ($this->attendees as $attendee) {
            if ($attendee->getUser()->getId() === $user->getId()) {
                return $attendee;
            }
        }

        return null;
    }

    /**
     * Participants à l'image de la liste donnée : les nouveaux attendent une
     * réponse, les retirés partent, les réponses des autres sont gardées.
     *
     * @param list<User> $users
     *
     * @return list<User> personnes nouvellement invitées
     */
    public function syncAttendees(array $users): array
    {
        $keep = [];
        $added = [];
        foreach ($users as $user) {
            $keep[(string) $user->getId()] = true;
            if (null === $this->attendee($user)) {
                $isOrganizer = null !== $this->organizer && $this->organizer->getId() === $user->getId();
                $this->attendees->add(new Attendee($this, $user, $isOrganizer ? AttendeeStatus::ACCEPTED : AttendeeStatus::NEEDS_ACTION));
                if (!$isOrganizer) {
                    $added[] = $user;
                }
            }
        }
        foreach ($this->attendees->toArray() as $attendee) {
            if (!isset($keep[(string) $attendee->getUser()->getId()])) {
                $this->attendees->removeElement($attendee);
            }
        }

        return $added;
    }

    public function isOrganizer(User $user): bool
    {
        return null !== $this->organizer && $this->organizer->getId() === $user->getId();
    }

    private static function utc(\DateTimeImmutable $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value->format('Y-m-d H:i:s'), new \DateTimeZone('UTC'));
    }
}
