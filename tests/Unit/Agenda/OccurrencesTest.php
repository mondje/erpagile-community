<?php

declare(strict_types=1);

namespace App\Tests\Unit\Agenda;

use App\Modules\Agenda\Application\Ics;
use App\Modules\Agenda\Application\Occurrences;
use App\Modules\Agenda\Domain\Entity\Event;
use App\Modules\Agenda\Domain\Enum\Recurrence;
use PHPUnit\Framework\TestCase;

/**
 * Répétition des événements : même heure locale malgré le changement
 * d'heure, 31 sauté les mois courts, fin de répétition, occurrences
 * supprimées, journée entière ; export iCalendar.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class OccurrencesTest extends TestCase
{
    private static function utc(string $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value, new \DateTimeZone('UTC'));
    }

    /** @return list<string> */
    private static function starts(Event $event, string $from, string $to, string $zone = 'UTC'): array
    {
        return array_map(static fn (array $o) => $o['start']->setTimezone(new \DateTimeZone($zone))->format('Y-m-d H:i'), Occurrences::between($event, self::utc($from), self::utc($to)));
    }

    public function testRepetitionHebdomadaireALaMemeHeureLocale(): void
    {
        $zone = new \DateTimeZone('Europe/Paris');
        $event = (new Event())->setTitle('Point équipe')->setTimezone('Europe/Paris')
            ->setPeriod(new \DateTimeImmutable('2026-10-19 09:00', $zone), new \DateTimeImmutable('2026-10-19 09:30', $zone))
            ->setRecurrence(Recurrence::WEEKLY);
        // Passage à l'heure d'hiver le 25 octobre : toujours 9 h à Paris.
        self::assertSame(['2026-10-19 09:00', '2026-10-26 09:00', '2026-11-02 09:00'], self::starts($event, '2026-10-18', '2026-11-03', 'Europe/Paris'));
        $occurrences = Occurrences::between($event, self::utc('2026-10-25'), self::utc('2026-10-27'));
        self::assertSame('08:00', $occurrences[0]['start']->format('H:i'), 'UTC+1 en hiver');
        self::assertSame(30, ($occurrences[0]['end']->getTimestamp() - $occurrences[0]['start']->getTimestamp()) / 60);
    }

    public function testMensuelLe31EtFinDeRepetition(): void
    {
        $event = (new Event())->setPeriod(self::utc('2026-01-31 14:00'), self::utc('2026-01-31 15:00'))
            ->setRecurrence(Recurrence::MONTHLY, 1, new \DateTimeImmutable('2026-07-15'));
        self::assertSame(['2026-01-31 14:00', '2026-03-31 14:00', '2026-05-31 14:00'], self::starts($event, '2026-01-01', '2027-01-01'));
    }

    public function testIntervalleExceptionsEtPeriodeLointaine(): void
    {
        $event = (new Event())->setPeriod(self::utc('2020-01-01 08:00'), self::utc('2020-01-01 09:00'))->setRecurrence(Recurrence::DAILY, 2);
        $event->addException('2026-11-13');
        self::assertSame(['2026-11-11 08:00', '2026-11-15 08:00'], self::starts($event, '2026-11-10', '2026-11-16'));
        self::assertTrue(Occurrences::occursOn($event, '2026-11-15'));
        self::assertFalse(Occurrences::occursOn($event, '2026-11-14'), 'Hors du rythme d\'un jour sur deux');
        self::assertFalse(Occurrences::occursOn($event, '2026-11-13'), 'Occurrence supprimée');
    }

    public function testJourneeEntiereSurPlusieursJours(): void
    {
        $event = (new Event())->setAllDay(true)->setTimezone('Africa/Abidjan')->setPeriod(self::utc('2026-12-24'), self::utc('2026-12-26'));
        $occurrences = Occurrences::between($event, self::utc('2026-12-25 10:00'), self::utc('2026-12-25 11:00'));
        self::assertCount(1, $occurrences, 'Le 25 est dans l\'événement');
        self::assertSame(['2026-12-24', '2026-12-26'], [$occurrences[0]['start']->format('Y-m-d'), $occurrences[0]['end']->format('Y-m-d')]);
        self::assertSame([], Occurrences::between($event, self::utc('2026-12-27'), self::utc('2026-12-28')));
        $yearly = (new Event())->setAllDay(true)->setPeriod(self::utc('2024-02-29'), self::utc('2024-02-29'))->setRecurrence(Recurrence::YEARLY);
        self::assertSame(['2028-02-29 00:00'], self::starts($yearly, '2025-01-01', '2029-01-01'), '29 février : années bissextiles seulement');
    }

    public function testExportICalendar(): void
    {
        $event = (new Event())->setTitle('Revue, budget; 2027')->setLocation('Salle Lagune')
            ->setDescription(str_repeat('Ordre du jour très détaillé ', 6))
            ->setPeriod(self::utc('2026-11-16 09:00'), self::utc('2026-11-16 10:30'))->setRecurrence(Recurrence::WEEKLY, 1, new \DateTimeImmutable('2026-12-21'));
        $event->addException('2026-11-23');
        $ics = Ics::event($event, 'ERP Agile', 'erp.test');
        self::assertStringContainsString("SUMMARY:Revue\\, budget\; 2027\r\n", $ics);
        self::assertStringContainsString("DTSTART:20261116T090000Z\r\n", $ics);
        self::assertStringContainsString("RRULE:FREQ=WEEKLY;INTERVAL=1;UNTIL=20261221T235959Z\r\n", $ics);
        self::assertStringContainsString("EXDATE:20261123T090000Z\r\n", $ics);
        foreach (explode("\r\n", $ics) as $line) {
            self::assertLessThanOrEqual(75, strlen($line));
        }
    }
}
