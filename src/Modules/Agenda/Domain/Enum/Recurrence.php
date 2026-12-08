<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Domain\Enum;

/**
 * Répétition d'un événement (tous les N jours, semaines, mois ou ans).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum Recurrence: string
{
    case NONE = 'none';
    case DAILY = 'daily';
    case WEEKLY = 'weekly';
    case MONTHLY = 'monthly';
    case YEARLY = 'yearly';

    /** Règle iCalendar (RFC 5545). */
    public function rrule(): ?string
    {
        return match ($this) {
            self::NONE => null,
            self::DAILY => 'DAILY',
            self::WEEKLY => 'WEEKLY',
            self::MONTHLY => 'MONTHLY',
            self::YEARLY => 'YEARLY',
        };
    }
}
