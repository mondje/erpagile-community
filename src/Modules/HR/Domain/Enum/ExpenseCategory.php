<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum ExpenseCategory: string
{
    case TRAVEL = 'travel';
    case MEALS = 'meals';
    case ACCOMMODATION = 'accommodation';
    case TRANSPORT = 'transport';
    case SUPPLIES = 'supplies';
    case TRAINING = 'training';
    case OTHER = 'other';
}
