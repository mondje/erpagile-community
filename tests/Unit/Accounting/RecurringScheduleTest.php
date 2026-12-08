<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Modules\Accounting\Domain\Entity\RecurringInvoice;
use App\Modules\Accounting\Domain\Enum\RecurringFrequency;
use App\Modules\Accounting\Domain\Enum\RecurringStatus;
use PHPUnit\Framework\TestCase;

/**
 * Échéances d'un contrat récurrent : même jour du mois sans dérive, rythmes
 * et intervalles, périodes couvertes, fin de contrat.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class RecurringScheduleTest extends TestCase
{
    private function contract(string $start, RecurringFrequency $frequency = RecurringFrequency::MONTHLY, int $interval = 1, ?string $end = null): RecurringInvoice
    {
        return (new RecurringInvoice())->setStartDate(new \DateTime($start))->setFrequency($frequency)->setIntervalCount($interval)
            ->setEndDate(null === $end ? null : new \DateTime($end));
    }

    public function testLe31ResteLe31(): void
    {
        $c = $this->contract('2027-01-31');
        $dates = array_map(static fn (int $n) => $c->occurrenceDate($n)?->format('Y-m-d'), range(0, 4));
        self::assertSame(['2027-01-31', '2027-02-28', '2027-03-31', '2027-04-30', '2027-05-31'], $dates);
        self::assertSame('2028-02-29', $this->contract('2028-01-31')->occurrenceDate(1)?->format('Y-m-d'));
    }

    public function testRythmesEtIntervalles(): void
    {
        self::assertSame('2027-04-15', $this->contract('2027-01-15', RecurringFrequency::QUARTERLY)->occurrenceDate(1)?->format('Y-m-d'));
        self::assertSame('2027-07-15', $this->contract('2027-01-15', RecurringFrequency::SEMIANNUAL)->occurrenceDate(1)?->format('Y-m-d'));
        self::assertSame('2029-01-15', $this->contract('2027-01-15', RecurringFrequency::YEARLY)->occurrenceDate(2)?->format('Y-m-d'));
        self::assertSame('2027-05-15', $this->contract('2027-01-15', RecurringFrequency::MONTHLY, 2)->occurrenceDate(2)?->format('Y-m-d'));
        self::assertSame(6, $this->contract('2027-01-15', RecurringFrequency::QUARTERLY, 2)->getPeriodMonths());
    }

    public function testPeriodeCouverte(): void
    {
        [$from, $to] = $this->contract('2027-01-31')->period(1);
        self::assertSame('2027-02-28', $from?->format('Y-m-d'));
        self::assertSame('2027-03-30', $to?->format('Y-m-d'));
    }

    public function testFinDeContrat(): void
    {
        $c = $this->contract('2027-01-10', end: '2027-02-10')->setStatus(RecurringStatus::ACTIVE);
        $c->refreshNextDate();
        self::assertSame('2027-01-10', $c->getNextDate()?->format('Y-m-d'));
        $c->markIssued(new \DateTime('2027-01-10'), 'FAC-1');
        self::assertSame('2027-02-10', $c->getNextDate()?->format('Y-m-d'));
        $c->markIssued(new \DateTime('2027-02-10'), 'FAC-2');
        self::assertNull($c->getNextDate());
        self::assertSame(RecurringStatus::ENDED, $c->getStatus());
        self::assertSame(2, $c->getOccurrences());
    }
}
