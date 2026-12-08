<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Enum;

/**
 * Rythme d'un contrat de facturation récurrente (multiplié par l'intervalle :
 * « tous les 2 mois »).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum RecurringFrequency: string
{
    case MONTHLY = 'monthly';
    case QUARTERLY = 'quarterly';
    case SEMIANNUAL = 'semiannual';
    case YEARLY = 'yearly';

    public function months(): int
    {
        return match ($this) {
            self::MONTHLY => 1,
            self::QUARTERLY => 3,
            self::SEMIANNUAL => 6,
            self::YEARLY => 12,
        };
    }
}
