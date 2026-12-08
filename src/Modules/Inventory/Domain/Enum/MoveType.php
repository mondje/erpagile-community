<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum MoveType: string
{
    case RECEIPT = 'receipt';
    case DELIVERY = 'delivery';
    case INTERNAL = 'internal';
    case ADJUSTMENT = 'adjustment';
}
