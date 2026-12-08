<?php

declare(strict_types=1);

namespace App\Core\Schedule;

/**
 * Fréquence d'une tâche, écrite en texte court :
 * - `every:N` : toutes les N minutes (5 à 1440) ;
 * - `daily:HH:MM` : chaque jour à l'heure dite ;
 * - `weekly:D:HH:MM` : chaque semaine, jour ISO D (1 = lundi) ;
 * - `monthly:J:HH:MM` : chaque mois, le jour J (1 à 28).
 * Les heures sont celles du fuseau du serveur.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ScheduleRule
{
    private function __construct(public readonly string $kind, public readonly int $every = 0, public readonly int $day = 0, public readonly int $hour = 0, public readonly int $minute = 0)
    {
    }

    /** @throws \InvalidArgumentException fréquence illisible (clé `rule.invalid`) */
    public static function parse(string $rule): self
    {
        $rule = trim($rule);
        if (preg_match('/^every:(\d{1,4})$/', $rule, $m)) {
            $every = (int) $m[1];
            if ($every >= 5 && $every <= 1440) {
                return new self('every', every: $every);
            }
        } elseif (preg_match('/^daily:(\d{2}):(\d{2})$/', $rule, $m)) {
            return self::timed('daily', 0, (int) $m[1], (int) $m[2]);
        } elseif (preg_match('/^weekly:([1-7]):(\d{2}):(\d{2})$/', $rule, $m)) {
            return self::timed('weekly', (int) $m[1], (int) $m[2], (int) $m[3]);
        } elseif (preg_match('/^monthly:(\d{1,2}):(\d{2}):(\d{2})$/', $rule, $m) && (int) $m[1] >= 1 && (int) $m[1] <= 28) {
            return self::timed('monthly', (int) $m[1], (int) $m[2], (int) $m[3]);
        }

        throw new \InvalidArgumentException('rule.invalid');
    }

    public static function isValid(string $rule): bool
    {
        try {
            self::parse($rule);

            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    /** Prochaine exécution strictement après `$after`. */
    public function next(\DateTimeImmutable $after): \DateTimeImmutable
    {
        $after = $after->setTime((int) $after->format('H'), (int) $after->format('i'));
        if ('every' === $this->kind) {
            return $after->modify('+'.$this->every.' minutes');
        }
        $candidate = $after->setTime($this->hour, $this->minute);
        if ('daily' === $this->kind) {
            return $candidate > $after ? $candidate : $candidate->modify('+1 day');
        }
        if ('weekly' === $this->kind) {
            $shift = ($this->day - (int) $candidate->format('N') + 7) % 7;
            $candidate = $candidate->modify('+'.$shift.' days');

            return $candidate > $after ? $candidate : $candidate->modify('+7 days');
        }
        $candidate = $candidate->setDate((int) $candidate->format('Y'), (int) $candidate->format('n'), $this->day);

        if ($candidate > $after) {
            return $candidate;
        }
        $month = $candidate->modify('first day of next month');

        return $month->setDate((int) $month->format('Y'), (int) $month->format('n'), $this->day)->setTime($this->hour, $this->minute);
    }

    public function __toString(): string
    {
        $time = sprintf('%02d:%02d', $this->hour, $this->minute);

        return match ($this->kind) {
            'every' => 'every:'.$this->every,
            'daily' => 'daily:'.$time,
            'weekly' => 'weekly:'.$this->day.':'.$time,
            default => 'monthly:'.$this->day.':'.$time,
        };
    }

    private static function timed(string $kind, int $day, int $hour, int $minute): self
    {
        if ($hour > 23 || $minute > 59) {
            throw new \InvalidArgumentException('rule.invalid');
        }

        return new self($kind, day: $day, hour: $hour, minute: $minute);
    }
}
