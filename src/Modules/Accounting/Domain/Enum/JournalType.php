<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum JournalType: string
{
    case SALE = 'sale';
    case PURCHASE = 'purchase';
    case BANK = 'bank';
    case CASH = 'cash';
    case GENERAL = 'general';
}
