<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Application;

use App\Entity\Module;
use App\Entity\User;
use App\Modules\Agenda\Application\Occurrences;
use App\Modules\Agenda\Domain\Entity\Attendee;
use App\Modules\Agenda\Domain\Entity\Event;
use App\Modules\Agenda\Domain\Enum\AttendeeStatus;
use App\Modules\Agenda\Domain\Enum\Recurrence;
use App\Modules\Discuss\Domain\Entity\Presence;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * Présence et frappe en cours.
 *
 * - En ligne : application ouverte il y a moins de 2 minutes ; absent : moins
 *   de 15 minutes ; sinon hors ligne. En réunion : un événement de l'Agenda
 *   (non refusé, hors journée entière) en cours, si l'Agenda est installé.
 * - « Ne pas déranger » jusqu'à une heure : pas de notification.
 * - « En train d'écrire » : signal éphémère (6 s) gardé dans le cache.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class PresenceTracker
{
    public const ONLINE_SECONDS = 120;
    public const AWAY_SECONDS = 900;
    public const TYPING_SECONDS = 6;

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly CacheItemPoolInterface $cache,
    ) {
    }

    /** Signe de vie (au plus une écriture toutes les 20 secondes). */
    public function seen(User $user): void
    {
        $this->em->getConnection()->executeStatement(
            'INSERT INTO dsc_presence (user_id, last_seen_at) VALUES (:user, :now)
             ON CONFLICT (user_id) DO UPDATE SET last_seen_at = EXCLUDED.last_seen_at
             WHERE dsc_presence.last_seen_at IS NULL OR dsc_presence.last_seen_at < :threshold',
            ['user' => (string) $user->getId(), 'now' => (new \DateTimeImmutable())->format('Y-m-d H:i:s'), 'threshold' => (new \DateTimeImmutable('-20 seconds'))->format('Y-m-d H:i:s')],
        );
    }

    public function presence(User $user): Presence
    {
        $presence = $this->em->getRepository(Presence::class)->find($user->getId());
        if (!$presence instanceof Presence) {
            $presence = new Presence($user);
            $this->em->persist($presence);
        }

        return $presence;
    }

    /**
     * @param list<string> $userIds
     *
     * @return array<string, array{state: string, dnd: bool, lastSeenAt: ?string}>
     */
    public function states(array $userIds): array
    {
        $userIds = array_values(array_unique($userIds));
        if ([] === $userIds) {
            return [];
        }
        $rows = $this->em->getConnection()->fetchAllAssociative(
            'SELECT user_id, last_seen_at, dnd_until FROM dsc_presence WHERE user_id IN (?)',
            [$userIds],
            [\Doctrine\DBAL\ArrayParameterType::STRING],
        );
        $now = new \DateTimeImmutable();
        $byUser = [];
        foreach ($rows as $row) {
            $byUser[(string) $row['user_id']] = $row;
        }
        $meeting = $this->inMeeting($userIds, $now);
        $out = [];
        foreach ($userIds as $id) {
            $row = $byUser[$id] ?? null;
            $seen = null === ($row['last_seen_at'] ?? null) ? null : new \DateTimeImmutable((string) $row['last_seen_at']);
            $age = null === $seen ? PHP_INT_MAX : $now->getTimestamp() - $seen->getTimestamp();
            $state = $age <= self::ONLINE_SECONDS ? 'online' : ($age <= self::AWAY_SECONDS ? 'away' : 'offline');
            if (isset($meeting[$id]) && 'offline' !== $state) {
                $state = 'meeting';
            }
            $dnd = null !== ($row['dnd_until'] ?? null) && new \DateTimeImmutable((string) $row['dnd_until']) > $now;
            $out[$id] = ['state' => $state, 'dnd' => $dnd, 'lastSeenAt' => $seen?->format(\DATE_ATOM)];
        }

        return $out;
    }

    // ── Frappe en cours ──

    public function typing(string $channelId, User $user): void
    {
        $item = $this->cache->getItem('dsc_typing_'.$channelId);
        $typing = $item->isHit() && is_array($item->get()) ? $item->get() : [];
        $now = time();
        $typing = array_filter($typing, static fn (array $t) => $t['until'] > $now);
        $typing[(string) $user->getId()] = ['name' => Discussion::name($user), 'until' => $now + self::TYPING_SECONDS];
        $this->cache->save($item->set($typing)->expiresAfter(self::TYPING_SECONDS * 2));
    }

    /** Fin de frappe (message envoyé). */
    public function stopTyping(string $channelId, User $user): void
    {
        $item = $this->cache->getItem('dsc_typing_'.$channelId);
        if (!$item->isHit() || !is_array($item->get())) {
            return;
        }
        $typing = $item->get();
        unset($typing[(string) $user->getId()]);
        $this->cache->save($item->set($typing)->expiresAfter(self::TYPING_SECONDS * 2));
    }

    /** @return list<array{id: string, name: string}> personnes qui écrivent, sauf moi */
    public function typers(string $channelId, User $me): array
    {
        $item = $this->cache->getItem('dsc_typing_'.$channelId);
        if (!$item->isHit() || !is_array($item->get())) {
            return [];
        }
        $now = time();
        $out = [];
        foreach ($item->get() as $id => $t) {
            if ($t['until'] > $now && (string) $id !== (string) $me->getId()) {
                $out[] = ['id' => (string) $id, 'name' => (string) $t['name']];
            }
        }

        return $out;
    }

    /**
     * Personnes dans un événement de l'Agenda en cours.
     *
     * @param list<string> $userIds
     *
     * @return array<string, true>
     */
    private function inMeeting(array $userIds, \DateTimeImmutable $now): array
    {
        if (!class_exists(Event::class) || null === $this->em->getRepository(Module::class)->findOneBy(['code' => 'agenda', 'installed' => true])) {
            return [];
        }
        $utcNow = $now->setTimezone(new \DateTimeZone('UTC'));
        /** @var list<Event> $events */
        // Sous-requête : pas de DISTINCT sur agd_events (colonne JSON), collection des participants intacte.
        $events = $this->em->createQueryBuilder()->select('e')->from(Event::class, 'e')
            ->where('e.id IN (SELECT IDENTITY(at.event) FROM '.Attendee::class.' at WHERE IDENTITY(at.user) IN (:users))')->setParameter('users', $userIds)
            ->andWhere('e.allDay = false AND e.startsAt <= :now')->setParameter('now', $utcNow)
            ->andWhere('(e.recurrence = :none AND e.endsAt > :now) OR (e.recurrence != :none AND (e.recurrenceUntil IS NULL OR e.recurrenceUntil >= :today))')
            ->setParameter('none', Recurrence::NONE)->setParameter('today', $utcNow->modify('-1 day')->format('Y-m-d'))
            ->getQuery()->getResult();
        $out = [];
        foreach ($events as $event) {
            if ([] === Occurrences::between($event, $utcNow, $utcNow->modify('+1 second'))) {
                continue;
            }
            foreach ($event->getAttendees() as $attendee) {
                $id = (string) $attendee->getUser()?->getId();
                if (in_array($id, $userIds, true) && AttendeeStatus::DECLINED !== $attendee->getStatus()) {
                    $out[$id] = true;
                }
            }
        }

        return $out;
    }
}
