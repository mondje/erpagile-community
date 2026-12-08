<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Application;

use App\Modules\Agenda\Domain\Entity\Event;
use App\Modules\Agenda\Domain\Enum\Recurrence;

/**
 * Occurrences d'un événement dans une période : répétition à la même heure
 * locale (fuseau de l'événement, changements d'heure compris), le 31 sauté
 * les mois qui n'en ont pas (et le 29 février hors années bissextiles),
 * occurrences supprimées écartées.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Occurrences
{
    /** Garde-fou : nombre maximal d'occurrences calculées par appel. */
    private const MAX = 1500;

    /**
     * @return list<array{start: \DateTimeImmutable, end: \DateTimeImmutable, key: string}>
     *                                                                                      `key` = jour local de l'occurrence (AAAA-MM-JJ)
     */
    public static function between(Event $event, \DateTimeImmutable $from, \DateTimeImmutable $to): array
    {
        $utc = new \DateTimeZone('UTC');
        $zone = self::zone($event);
        $start = $event->getStartsAt()->setTimezone($zone);
        $end = $event->getEndsAt()->setTimezone($zone);
        // Journée entière : le dernier jour est inclus.
        $length = $event->isAllDay() ? (int) $start->diff($end)->days + 1 : $end->getTimestamp() - $start->getTimestamp();
        $until = $event->getRecurrenceUntil()?->format('Y-m-d');
        $exceptions = array_flip($event->getExceptions());
        $recurrence = $event->getRecurrence();
        $interval = max(1, $event->getRecurrenceInterval());

        $out = [];
        $n = self::firstIndex($event, $start, $from, $length);
        for ($guard = 0; $guard < self::MAX * 4 && count($out) < self::MAX; ++$guard, ++$n) {
            if (Recurrence::NONE === $recurrence && $n > 0) {
                break;
            }
            $occurrence = self::nth($start, $recurrence, $n * $interval);
            if (null === $occurrence) {
                continue; // 31 d'un mois plus court, 29 février…
            }
            $key = $occurrence->format('Y-m-d');
            if (null !== $until && $key > $until) {
                break;
            }
            $finish = $event->isAllDay() ? $occurrence->modify("+{$length} days") : $occurrence->modify("+{$length} seconds");
            if ($occurrence->setTimezone($utc) >= $to) {
                break;
            }
            if ($finish->setTimezone($utc) <= $from || isset($exceptions[$key])) {
                continue;
            }
            $out[] = [
                'start' => $occurrence->setTimezone($utc),
                // Journée entière : fin rendue comme le dernier jour inclus.
                'end' => ($event->isAllDay() ? $finish->modify('-1 day') : $finish)->setTimezone($utc),
                'key' => $key,
            ];
        }

        return $out;
    }

    /** Une occurrence de cet événement commence-t-elle ce jour local ? */
    public static function occursOn(Event $event, string $day): bool
    {
        $zone = self::zone($event);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $day, $zone);
        if (false === $date) {
            return false;
        }
        foreach (self::between($event, $date->modify('-1 day')->setTimezone(new \DateTimeZone('UTC')), $date->modify('+2 days')->setTimezone(new \DateTimeZone('UTC'))) as $occurrence) {
            if ($occurrence['key'] === $day) {
                return true;
            }
        }

        return false;
    }

    public static function zone(Event $event): \DateTimeZone
    {
        if ($event->isAllDay()) {
            return new \DateTimeZone('UTC');
        }
        try {
            return new \DateTimeZone($event->getTimezone());
        } catch (\Exception) {
            return new \DateTimeZone('UTC');
        }
    }

    /** n-ième pas de la répétition (n déjà multiplié par l'intervalle), à la même heure locale. */
    private static function nth(\DateTimeImmutable $start, Recurrence $recurrence, int $n): ?\DateTimeImmutable
    {
        if (0 === $n) {
            return $start;
        }
        [$year, $month, $day] = array_map('intval', explode('-', $start->format('Y-m-d')));
        $time = $start->format('H:i:s');

        return match ($recurrence) {
            Recurrence::NONE => null,
            Recurrence::DAILY => $start->modify("+{$n} days"),
            Recurrence::WEEKLY => $start->modify('+'.(7 * $n).' days'),
            Recurrence::MONTHLY => self::at($year + intdiv($month - 1 + $n, 12), ($month - 1 + $n) % 12 + 1, $day, $time, $start->getTimezone()),
            Recurrence::YEARLY => self::at($year + $n, $month, $day, $time, $start->getTimezone()),
        };
    }

    private static function at(int $year, int $month, int $day, string $time, \DateTimeZone $zone): ?\DateTimeImmutable
    {
        if (!checkdate($month, $day, $year)) {
            return null;
        }

        return new \DateTimeImmutable(sprintf('%04d-%02d-%02d %s', $year, $month, $day, $time), $zone);
    }

    /** Premier indice utile : on saute les occurrences bien antérieures à la période. */
    private static function firstIndex(Event $event, \DateTimeImmutable $start, \DateTimeImmutable $from, int $length): int
    {
        $interval = max(1, $event->getRecurrenceInterval());
        $lengthDays = $event->isAllDay() ? $length : (int) ceil($length / 86400);
        $gapDays = (int) floor(($from->getTimestamp() - $start->getTimestamp()) / 86400) - $lengthDays - 2;
        if ($gapDays <= 0) {
            return 0;
        }

        return match ($event->getRecurrence()) {
            Recurrence::DAILY => intdiv($gapDays, $interval),
            Recurrence::WEEKLY => intdiv($gapDays, 7 * $interval),
            Recurrence::MONTHLY => max(0, intdiv(intdiv($gapDays, 31), $interval)),
            Recurrence::YEARLY => max(0, intdiv(intdiv($gapDays, 366), $interval)),
            Recurrence::NONE => 0,
        };
    }
}
