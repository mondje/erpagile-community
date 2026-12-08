<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum MoveStatus: string
{
    case DRAFT = 'draft';
    case DONE = 'done';
    case CANCELLED = 'cancelled';
}
