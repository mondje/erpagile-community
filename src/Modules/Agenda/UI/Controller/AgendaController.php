<?php

declare(strict_types=1);

namespace App\Modules\Agenda\UI\Controller;

use App\Controller\AbstractController;
use App\Core\Chatter\RecordResolver;
use App\Entity\Module;
use App\Entity\RecordActivity;
use App\Entity\User;
use App\Modules\Agenda\Application\Ics;
use App\Modules\Agenda\Application\Occurrences;
use App\Modules\Agenda\Domain\Entity\Attendee;
use App\Modules\Agenda\Domain\Entity\Event;
use App\Modules\Agenda\Domain\Enum\AttendeeStatus;
use App\Modules\Agenda\Domain\Enum\Privacy;
use App\Modules\Agenda\Domain\Enum\Recurrence;
use App\Modules\Agenda\Security\EventVoter;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Uid\Uuid;

/**
 * API de l'agenda partagé.
 *
 * - `GET /events?from=&to=&users=` : occurrences des événements des personnes
 *   choisies (soi par défaut) dans la période ; un événement privé d'un
 *   collègue s'affiche « Occupé », sans détail. `activities=1` ajoute mes
 *   activités planifiées sur les fiches (fil d'activité).
 * - Création, modification et suppression par l'organisateur ; réponse des
 *   participants ; export iCalendar ; collègues en conflit signalés.
 * - Les invités sont avertis par un message direct de la discussion (module
 *   installé), avec le lien de l'événement.
 *
 * Ouvert à tout utilisateur actif (`access: all` du manifeste) ; les droits
 * tiennent à l'organisation et à la participation (`EventVoter`).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(path: '/api/agenda', name: 'agenda_')]
class AgendaController extends AbstractController
{
    /** Période maximale d'une lecture (vue mois = 6 semaines). */
    private const MAX_DAYS = 100;

    /** Durée maximale d'un événement. */
    private const MAX_EVENT_DAYS = 62;

    private const MAX_ATTENDEES = 50;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly RecordResolver $records,
    ) {
    }

    // ── Lecture ─────────────────────────────────────────────────────────────

    #[Route(path: '/events', name: 'events', methods: ['GET'])]
    public function events(Request $request): Response
    {
        $me = $this->getUserOrThrow();
        $from = self::instant((string) $request->query->get('from', ''));
        $to = self::instant((string) $request->query->get('to', ''));
        if (null === $from || null === $to || $to <= $from || $from->diff($to)->days > self::MAX_DAYS) {
            return $this->refuse('agenda.period.invalid', 'from');
        }
        $ids = array_values(array_filter(explode(',', (string) $request->query->get('users', '')), static fn (string $id) => Uuid::isValid($id)));
        $users = [] === $ids ? [$me] : $this->em->getRepository(User::class)->findBy(['id' => array_slice($ids, 0, 30), 'isActive' => true]);
        if ([] === $users) {
            $users = [$me];
        }
        $selected = array_map(static fn (User $u) => (string) $u->getId(), $users);

        $rows = [];
        foreach ($this->candidates($users, $from, $to) as $event) {
            $calendars = array_values(array_filter(array_map(static fn (Attendee $a) => (string) $a->getUser()->getId(), $event->getAttendees()->toArray()), static fn (string $id) => in_array($id, $selected, true)));
            foreach (Occurrences::between($event, $from, $to) as $occurrence) {
                $rows[] = ['type' => 'event'] + $this->present($event, $me, $occurrence) + ['calendars' => $calendars];
            }
        }

        if ($request->query->getBoolean('activities')) {
            foreach ($this->activities($me, $from, $to) as $activity) {
                $rows[] = $activity;
            }
        }
        usort($rows, static fn (array $a, array $b) => [$a['start'], $a['title']] <=> [$b['start'], $b['title']]);

        return $this->json(['data' => $rows, 'users' => array_map(fn (User $u) => self::person($u, $me), $users)]);
    }

    #[Route(path: '/events/{id}', name: 'show', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function show(string $id): Response
    {
        $me = $this->getUserOrThrow();
        $event = $this->find($id);
        if (null === $event) {
            return $this->notFound();
        }

        return $this->json($this->present($event, $me));
    }

    /** Collègues de la société active qu'on peut inviter ou dont on affiche l'agenda. */
    #[Route(path: '/users', name: 'users', methods: ['GET'])]
    public function users(Request $request): Response
    {
        $me = $this->getUserOrThrow();
        $company = $this->currentCompany($request, $this->em);
        $q = mb_strtolower(trim((string) $request->query->get('q', '')));
        $qb = $this->em->createQueryBuilder()->select('u')->from(User::class, 'u')->where('u.isActive = true')
            ->orderBy('u.firstName')->addOrderBy('u.lastName')->setMaxResults(100);
        if (null !== $company) {
            $qb->join('u.authorizedCompanies', 'c')->andWhere('c = :company')->setParameter('company', $company);
        }
        if ('' !== $q) {
            $qb->andWhere('LOWER(u.firstName) LIKE :q OR LOWER(u.lastName) LIKE :q OR LOWER(u.email) LIKE :q')->setParameter('q', '%'.$q.'%');
        }

        return $this->json(array_map(fn (User $u) => self::person($u, $me), $qb->getQuery()->getResult()));
    }

    #[Route(path: '/events/{id}/ics', name: 'ics', requirements: ['id' => RouteRequirements::UUID], methods: ['GET'])]
    public function ics(string $id, Request $request): Response
    {
        $me = $this->getUserOrThrow();
        $event = $this->find($id);
        if (null === $event || $this->masked($event, $me)) {
            return $this->notFound();
        }
        $response = new Response(Ics::event($event, 'ERP Agile', $request->getHost() ?: 'erpagile'));
        $response->headers->set('Content-Type', 'text/calendar; charset=utf-8');
        $name = trim((string) preg_replace('/[^\p{L}\p{N} _-]+/u', '', $event->getTitle())) ?: 'evenement';
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $name.'.ics', 'evenement.ics'));

        return $response;
    }

    // ── Écriture ────────────────────────────────────────────────────────────

    #[Route(path: '/events', name: 'create', methods: ['POST'])]
    public function create(Request $request): Response
    {
        $me = $this->getUserOrThrow();
        $this->denyAccessUnlessGranted(EventVoter::USE, $me);
        $event = (new Event())->setOrganizer($me);
        $payload = $request->toArray();
        if (null !== ($refusal = $this->fill($event, $payload, $request))) {
            return $refusal;
        }
        $invited = $event->syncAttendees($this->attendees($payload, $me));
        $this->em->persist($event);
        $this->em->flush();
        $this->notify($me, $invited, 'agenda.notify.invited', $event);

        return $this->json($this->present($event, $me) + ['conflicts' => $this->conflicts($event)], Response::HTTP_CREATED);
    }

    #[Route(path: '/events/{id}', name: 'update', requirements: ['id' => RouteRequirements::UUID], methods: ['PUT'])]
    public function update(string $id, Request $request): Response
    {
        $me = $this->getUserOrThrow();
        $event = $this->find($id);
        if (null === $event) {
            return $this->notFound();
        }
        $this->denyAccessUnlessGranted(EventVoter::EDIT, $event);
        $payload = $request->toArray();
        $before = [$event->getStartsAt(), $event->getEndsAt(), $event->isAllDay(), $event->getRecurrence()];
        if (null !== ($refusal = $this->fill($event, $payload, $request))) {
            return $refusal;
        }
        $invited = array_key_exists('attendeeIds', $payload) ? $event->syncAttendees($this->attendees($payload, $event->getOrganizer() ?? $me)) : [];
        $moved = $before !== [$event->getStartsAt(), $event->getEndsAt(), $event->isAllDay(), $event->getRecurrence()];
        if ($moved) {
            // Nouvel horaire : les réponses déjà données sont redemandées.
            foreach ($event->getAttendees() as $attendee) {
                if (!$event->isOrganizer($attendee->getUser())) {
                    $attendee->setStatus(AttendeeStatus::NEEDS_ACTION);
                }
            }
        }
        $this->em->flush();
        $this->notify($me, $invited, 'agenda.notify.invited', $event);
        if ($moved) {
            $others = array_filter(array_map(static fn (Attendee $a) => $a->getUser(), $event->getAttendees()->toArray()), static fn (User $u) => !in_array($u, $invited, true));
            $this->notify($me, array_values($others), 'agenda.notify.moved', $event);
        }

        return $this->json($this->present($event, $me) + ['conflicts' => $this->conflicts($event)]);
    }

    /** Suppression de tout l'événement, ou d'une seule occurrence (`?occurrence=AAAA-MM-JJ`). */
    #[Route(path: '/events/{id}', name: 'delete', requirements: ['id' => RouteRequirements::UUID], methods: ['DELETE'])]
    public function delete(string $id, Request $request): Response
    {
        $me = $this->getUserOrThrow();
        $event = $this->find($id);
        if (null === $event) {
            return $this->notFound();
        }
        $this->denyAccessUnlessGranted(EventVoter::EDIT, $event);
        $occurrence = (string) $request->query->get('occurrence', '');
        if ('' !== $occurrence && Recurrence::NONE !== $event->getRecurrence()) {
            if (!Occurrences::occursOn($event, $occurrence)) {
                return $this->refuse('agenda.occurrence.unknown', 'occurrence');
            }
            $event->addException($occurrence);
            $this->em->flush();

            return new Response(null, Response::HTTP_NO_CONTENT);
        }
        $attendees = array_map(static fn (Attendee $a) => $a->getUser(), $event->getAttendees()->toArray());
        $this->notify($me, $attendees, 'agenda.notify.cancelled', $event, false);
        $this->em->remove($event);
        $this->em->flush();

        return new Response(null, Response::HTTP_NO_CONTENT);
    }

    #[Route(path: '/events/{id}/respond', name: 'respond', requirements: ['id' => RouteRequirements::UUID], methods: ['POST'])]
    public function respond(string $id, Request $request): Response
    {
        $me = $this->getUserOrThrow();
        $event = $this->find($id);
        if (null === $event) {
            return $this->notFound();
        }
        $this->denyAccessUnlessGranted(EventVoter::RESPOND, $event);
        $status = AttendeeStatus::tryFrom((string) ($request->toArray()['status'] ?? ''));
        if (null === $status || AttendeeStatus::NEEDS_ACTION === $status) {
            return $this->refuse('agenda.response.invalid', 'status');
        }
        $event->attendee($me)?->setStatus($status);
        $this->em->flush();

        return $this->json($this->present($event, $me));
    }

    // ── Outils ──────────────────────────────────────────────────────────────

    /**
     * Événements des personnes choisies qui peuvent avoir une occurrence dans la période.
     *
     * @param list<User> $users
     *
     * @return list<Event>
     */
    private function candidates(array $users, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        // Sous-requête plutôt que DISTINCT : PostgreSQL ne compare pas les colonnes JSON.
        $attending = $this->em->createQueryBuilder()->select('IDENTITY(a.event)')->from(Attendee::class, 'a')->where('a.user IN (:users)')->getDQL();

        return $this->em->createQueryBuilder()->select('e')->from(Event::class, 'e')
            ->where("e.id IN ({$attending})")
            ->andWhere('e.startsAt < :to')
            ->andWhere('(e.recurrence = :none AND e.endsAt >= :fromDay) OR (e.recurrence <> :none AND (e.recurrenceUntil IS NULL OR e.recurrenceUntil >= :fromDate))')
            ->setParameter('users', $users)
            ->setParameter('to', $to)
            ->setParameter('none', Recurrence::NONE->value)
            ->setParameter('fromDay', $from->modify('-1 day'))
            ->setParameter('fromDate', $from->modify('-1 day')->format('Y-m-d'))
            ->getQuery()->getResult();
    }

    /**
     * Mes activités planifiées (fil d'activité des fiches) de la période, comme événements d'une journée.
     *
     * @return list<array<string, mixed>>
     */
    private function activities(User $me, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $activities = $this->em->createQueryBuilder()->select('a')->from(RecordActivity::class, 'a')
            ->where('a.assignedTo = :me AND a.doneAt IS NULL AND a.dueDate >= :from AND a.dueDate <= :to')
            ->setParameter('me', $me)
            ->setParameter('from', $from->format('Y-m-d'))
            ->setParameter('to', $to->format('Y-m-d'))
            ->setMaxResults(300)->getQuery()->getResult();
        $today = (new \DateTimeImmutable('today'))->format('Y-m-d');

        return array_map(static function (RecordActivity $a) use ($today): array {
            $day = $a->getDueDate()?->format('Y-m-d') ?? $today;

            return [
                'type' => 'activity',
                'id' => (string) $a->getId(),
                'kind' => $a->getKind()->value,
                'title' => $a->getSummary(),
                'allDay' => true,
                'start' => $day,
                'end' => $day,
                'late' => $day < $today,
                'record' => ['key' => $a->getResourceKey(), 'id' => $a->getRecordId(), 'label' => $a->getRecordLabel(), 'route' => '/'.str_replace(':', '/', $a->getResourceKey()).'/'.$a->getRecordId()],
            ];
        }, $activities);
    }

    /**
     * Remplit l'événement depuis la requête ; renvoie un refus (422) si une donnée ne va pas.
     *
     * @param array<string, mixed> $payload
     */
    private function fill(Event $event, array $payload, Request $request): ?Response
    {
        if (array_key_exists('title', $payload) || null === $event->getId()) {
            $title = trim((string) ($payload['title'] ?? ''));
            if ('' === $title) {
                return $this->refuse('agenda.title.required', 'title');
            }
            $event->setTitle(mb_substr($title, 0, 160));
        }
        foreach (['description' => 5000, 'location' => 200] as $field => $max) {
            if (array_key_exists($field, $payload)) {
                $value = trim((string) $payload[$field]);
                if (mb_strlen($value) > $max) {
                    return $this->refuse('agenda.text.too_long', $field);
                }
                $event->{'set'.ucfirst($field)}('' === $value ? null : $value);
            }
        }
        if (array_key_exists('videoUrl', $payload)) {
            $url = trim((string) $payload['videoUrl']);
            if ('' !== $url && (!preg_match('#^https?://#i', $url) || false === filter_var($url, FILTER_VALIDATE_URL) || strlen($url) > 255)) {
                return $this->refuse('agenda.video.invalid', 'videoUrl');
            }
            $event->setVideoUrl('' === $url ? null : $url);
        }
        if (array_key_exists('privacy', $payload)) {
            $event->setPrivacy(Privacy::tryFrom((string) $payload['privacy']) ?? Privacy::PUBLIC);
        }
        if (array_key_exists('timezone', $payload)) {
            $zone = (string) $payload['timezone'];
            $event->setTimezone(in_array($zone, \DateTimeZone::listIdentifiers(), true) ? $zone : 'UTC');
        }

        if (array_key_exists('start', $payload) || array_key_exists('end', $payload) || array_key_exists('allDay', $payload) || null === $event->getId()) {
            $allDay = (bool) ($payload['allDay'] ?? $event->isAllDay());
            if ($allDay) {
                $start = self::day((string) ($payload['start'] ?? ''));
                $end = self::day((string) ($payload['end'] ?? ($payload['start'] ?? '')));
                if (null === $start || null === $end || $end < $start) {
                    return $this->refuse('agenda.period.invalid', 'end');
                }
            } else {
                $start = self::instant((string) ($payload['start'] ?? ''));
                $end = self::instant((string) ($payload['end'] ?? ''));
                if (null === $start || null === $end || $end <= $start) {
                    return $this->refuse('agenda.period.invalid', 'end');
                }
            }
            if ($start->diff($end)->days > self::MAX_EVENT_DAYS) {
                return $this->refuse('agenda.period.too_long', 'end');
            }
            $event->setAllDay($allDay)->setPeriod($start, $end);
        }

        if (array_key_exists('recurrence', $payload)) {
            $recurrence = Recurrence::tryFrom((string) $payload['recurrence']);
            if (null === $recurrence) {
                return $this->refuse('agenda.recurrence.invalid', 'recurrence');
            }
            $interval = (int) ($payload['recurrenceInterval'] ?? 1);
            if ($interval < 1 || $interval > 99) {
                return $this->refuse('agenda.recurrence.invalid', 'recurrenceInterval');
            }
            $until = null;
            if (Recurrence::NONE !== $recurrence && '' !== (string) ($payload['recurrenceUntil'] ?? '')) {
                $until = self::day((string) $payload['recurrenceUntil']);
                if (null === $until || $until->format('Y-m-d') < $event->getStartsAt()->setTimezone(Occurrences::zone($event))->format('Y-m-d')) {
                    return $this->refuse('agenda.recurrence.until', 'recurrenceUntil');
                }
            }
            $event->setRecurrence($recurrence, $interval, $until);
        }

        if (array_key_exists('record', $payload)) {
            $record = is_array($payload['record']) ? $payload['record'] : null;
            if (null === $record) {
                $event->setRecord(null, null, null);
            } else {
                $resolved = $this->records->resolve((string) ($record['module'] ?? ''), (string) ($record['resource'] ?? ''), (string) ($record['id'] ?? ''), $request->getLocale(), $this->currentCompany($request, $this->em));
                if (null === $resolved) {
                    return $this->refuse('agenda.record.not_found', 'record');
                }
                $event->setRecord($resolved['key'], (string) $record['id'], $resolved['label']);
            }
        }

        return null;
    }

    /**
     * Participants demandés (utilisateurs actifs), organisateur compris.
     *
     * @param array<string, mixed> $payload
     *
     * @return list<User>
     */
    private function attendees(array $payload, User $organizer): array
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', (array) ($payload['attendeeIds'] ?? [])), static fn (string $id) => Uuid::isValid($id))));
        $users = [] === $ids ? [] : $this->em->getRepository(User::class)->findBy(['id' => array_slice($ids, 0, self::MAX_ATTENDEES), 'isActive' => true]);
        $users = array_values(array_filter($users, static fn (User $u) => $u->getId() !== $organizer->getId()));

        return array_merge([$organizer], $users);
    }

    /**
     * Participants déjà pris pendant la première occurrence (réponse autre que « refusé »).
     *
     * @return list<string>
     */
    private function conflicts(Event $event): array
    {
        $first = Occurrences::between($event, $event->getStartsAt()->modify('-1 second'), $event->getStartsAt()->modify('+366 days'))[0] ?? null;
        if (null === $first) {
            return [];
        }
        $start = $first['start'];
        $end = $event->isAllDay() ? $first['end']->modify('+1 day') : $first['end'];
        $users = array_map(static fn (Attendee $a) => $a->getUser(), $event->getAttendees()->toArray());
        $busy = [];
        foreach ($this->candidates($users, $start, $end) as $other) {
            if ($other->getId() === $event->getId() || $other->isAllDay() !== $event->isAllDay()) {
                continue;
            }
            if ([] === Occurrences::between($other, $start, $end)) {
                continue;
            }
            foreach ($other->getAttendees() as $attendee) {
                if (AttendeeStatus::DECLINED !== $attendee->getStatus() && null !== ($mine = $event->attendee($attendee->getUser())) && AttendeeStatus::DECLINED !== $mine->getStatus()) {
                    $busy[(string) $attendee->getUser()->getId()] = self::name($attendee->getUser());
                }
            }
        }

        return array_values($busy);
    }

    /**
     * Forme JSON d'un événement (ou d'une de ses occurrences).
     *
     * @param array{start: \DateTimeImmutable, end: \DateTimeImmutable, key: string}|null $occurrence
     *
     * @return array<string, mixed>
     */
    private function present(Event $event, User $me, ?array $occurrence = null): array
    {
        $start = $occurrence['start'] ?? $event->getStartsAt();
        $end = $occurrence['end'] ?? $event->getEndsAt();
        $format = static fn (\DateTimeImmutable $d) => $event->isAllDay() ? $d->format('Y-m-d') : $d->format(\DATE_ATOM);
        $base = [
            'id' => (string) $event->getId(),
            'occurrence' => $occurrence['key'] ?? $event->getStartsAt()->setTimezone(Occurrences::zone($event))->format('Y-m-d'),
            'start' => $format($start),
            'end' => $format($end),
            'allDay' => $event->isAllDay(),
            'recurrence' => ['kind' => $event->getRecurrence()->value, 'interval' => $event->getRecurrenceInterval(), 'until' => $event->getRecurrenceUntil()?->format('Y-m-d')],
            'privacy' => $event->getPrivacy()->value,
            'organizer' => null === $event->getOrganizer() ? null : self::person($event->getOrganizer(), $me),
        ];
        if ($this->masked($event, $me)) {
            return $base + ['masked' => true, 'title' => $this->getTranslator()->trans('agenda.busy', [], 'validators'), 'description' => null, 'location' => null, 'videoUrl' => null, 'attendees' => [], 'myStatus' => null, 'editable' => false, 'record' => null];
        }
        $mine = $event->attendee($me);

        return $base + [
            'masked' => false,
            'title' => $event->getTitle(),
            'description' => $event->getDescription(),
            'location' => $event->getLocation(),
            'videoUrl' => $event->getVideoUrl(),
            'timezone' => $event->getTimezone(),
            'attendees' => array_values(array_map(fn (Attendee $a) => self::person($a->getUser(), $me) + ['status' => $a->getStatus()->value, 'organizer' => $event->isOrganizer($a->getUser())], $event->getAttendees()->toArray())),
            'myStatus' => $mine?->getStatus()->value,
            'editable' => $this->isGranted(EventVoter::EDIT, $event),
            'record' => null === $event->getRecordKey() ? null : ['key' => $event->getRecordKey(), 'id' => $event->getRecordId(), 'label' => $event->getRecordLabel(), 'route' => '/'.str_replace(':', '/', $event->getRecordKey()).'/'.$event->getRecordId()],
        ];
    }

    /** Événement privé d'un collègue : on n'en montre que le créneau. */
    private function masked(Event $event, User $me): bool
    {
        return Privacy::PRIVATE === $event->getPrivacy() && null === $event->attendee($me) && !$event->isOrganizer($me);
    }

    /**
     * Message direct de la discussion aux personnes concernées (module installé) ; jamais bloquant.
     *
     * @param list<User> $to
     */
    private function notify(User $from, array $to, string $key, Event $event, bool $withLink = true): void
    {
        $to = array_values(array_filter($to, static fn (User $u) => $u->getId() !== $from->getId() && $u->isActive()));
        $class = 'App\\Modules\\Discuss\\Application\\Discussion';
        if ([] === $to || !class_exists($class) || null === $this->em->getRepository(Module::class)->findOneBy(['code' => 'discuss', 'installed' => true, 'enabled' => true])) {
            return;
        }
        $zone = Occurrences::zone($event);
        $when = $event->isAllDay()
            ? $event->getStartsAt()->format('d/m/Y').($event->getEndsAt() > $event->getStartsAt() ? ' → '.$event->getEndsAt()->format('d/m/Y') : '')
            : $event->getStartsAt()->setTimezone($zone)->format('d/m/Y H:i').' – '.$event->getEndsAt()->setTimezone($zone)->format('H:i');
        $text = $this->getTranslator()->trans($key, ['%title%' => $event->getTitle(), '%when%' => $when], 'validators');
        foreach ($to as $user) {
            try {
                $discussion = new $class($this->em);
                $channel = $discussion->openDirect($from, [$user]);
                $discussion->post($channel, $from, $text.($withLink ? "\n/agenda/events/".$event->getId() : ''), []);
                $this->em->flush();
            } catch (\Throwable $e) {
                $this->logErr($e);
            }
        }
    }

    private function find(string $id): ?Event
    {
        return $this->em->getRepository(Event::class)->find($id);
    }

    private function refuse(string $key, string $field): Response
    {
        $message = $this->getTranslator()->trans($key, ['%max%' => self::MAX_EVENT_DAYS], 'validators');

        return $this->json(['title' => $message, 'violations' => [$field => [$message]]], Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    private function notFound(): Response
    {
        $message = $this->getTranslator()->trans('agenda.event.not_found', [], 'validators');

        return $this->json(['title' => $message], Response::HTTP_NOT_FOUND);
    }

    private static function instant(string $value): ?\DateTimeImmutable
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})$/', $value)) {
            return null;
        }
        try {
            return (new \DateTimeImmutable($value))->setTimezone(new \DateTimeZone('UTC'));
        } catch (\Exception) {
            return null;
        }
    }

    private static function day(string $value): ?\DateTimeImmutable
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('UTC'));

        return false === $date || $date->format('Y-m-d') !== $value ? null : $date;
    }

    private static function name(User $user): string
    {
        return trim($user->getFirstName().' '.$user->getLastName()) ?: (string) $user->getUsername();
    }

    /** @return array{id: string, name: string, initials: string, me: bool} */
    private static function person(User $user, User $me): array
    {
        $name = self::name($user);
        $parts = preg_split('/\s+/u', $name) ?: [];
        $initials = mb_strtoupper(implode('', array_map(static fn (string $p) => mb_substr($p, 0, 1), array_slice($parts, 0, 2))));

        return ['id' => (string) $user->getId(), 'name' => $name, 'initials' => $initials, 'photo' => $user->getPhoto(), 'me' => $user->getId() === $me->getId()];
    }
}
