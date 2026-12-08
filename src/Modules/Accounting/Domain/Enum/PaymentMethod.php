<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum PaymentMethod: string
{
    case CASH = 'cash';
    case BANK_TRANSFER = 'bank_transfer';
    case CHECK = 'check';
    case MOBILE_MONEY = 'mobile_money';
    case CARD = 'card';
}
