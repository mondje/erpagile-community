<?php

declare(strict_types=1);

namespace App\Tests\Unit\Schedule;

use App\Core\Schedule\ScheduleRule;
use PHPUnit\Framework\TestCase;

/**
 * Fréquences des tâches automatiques : lecture, prochaine exécution (jour,
 * semaine, mois, minutes) et refus des textes illisibles.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ScheduleRuleTest extends TestCase
{
    private static function when(string $when): \DateTimeImmutable
    {
        return new \DateTimeImmutable($when);
    }

    public function testChaqueJour(): void
    {
        $rule = ScheduleRule::parse('daily:06:00');
        self::assertSame('2026-11-15 06:00', $rule->next(self::when('2026-11-15 02:10'))->format('Y-m-d H:i'));
        self::assertSame('2026-11-16 06:00', $rule->next(self::when('2026-11-15 06:00'))->format('Y-m-d H:i'), 'Strictement après');
        self::assertSame('2026-11-16 06:00', $rule->next(self::when('2026-11-15 06:00:30'))->format('Y-m-d H:i'));
    }

    public function testToutesLesNMinutes(): void
    {
        $rule = ScheduleRule::parse('every:720');
        self::assertSame('2026-11-15 14:05', $rule->next(self::when('2026-11-15 02:05:40'))->format('Y-m-d H:i'));
    }

    public function testChaqueSemaineEtChaqueMois(): void
    {
        // Le 15 novembre 2026 est un dimanche.
        self::assertSame('2026-11-16 07:00', ScheduleRule::parse('weekly:1:07:00')->next(self::when('2026-11-15 10:00'))->format('Y-m-d H:i'));
        self::assertSame('2026-11-22 07:00', ScheduleRule::parse('weekly:7:07:00')->next(self::when('2026-11-15 10:00'))->format('Y-m-d H:i'));
        self::assertSame('2026-12-01 03:00', ScheduleRule::parse('monthly:1:03:00')->next(self::when('2026-11-15 10:00'))->format('Y-m-d H:i'));
        self::assertSame('2027-01-28 03:00', ScheduleRule::parse('monthly:28:03:00')->next(self::when('2026-12-28 03:00'))->format('Y-m-d H:i'));
        self::assertSame('2026-11-20 08:00', ScheduleRule::parse('monthly:20:08:00')->next(self::when('2026-11-15 10:00'))->format('Y-m-d H:i'));
    }

    public function testTextesIllisiblesRefuses(): void
    {
        foreach (['', 'daily', 'daily:25:00', 'daily:06:61', 'every:2', 'every:5000', 'weekly:8:07:00', 'monthly:31:03:00', 'cron:* * * * *'] as $text) {
            self::assertFalse(ScheduleRule::isValid($text), $text);
        }
        foreach (['every:5', 'every:1440', 'daily:00:00', 'weekly:7:23:59', 'monthly:28:12:30'] as $text) {
            self::assertTrue(ScheduleRule::isValid($text), $text);
            self::assertSame($text, (string) ScheduleRule::parse($text));
        }
    }
}
