<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Enum;

/**
 * Usage d'une taxe : ventes, achats ou les deux.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum TaxScope: string
{
    case SALE = 'sale';
    case PURCHASE = 'purchase';
    case BOTH = 'both';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $c) => $c->value, self::cases());
    }
}
