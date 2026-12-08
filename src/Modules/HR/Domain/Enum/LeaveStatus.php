<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum LeaveStatus: string
{
    case DRAFT = 'draft';
    case SUBMITTED = 'submitted';
    case APPROVED = 'approved';
    case REFUSED = 'refused';
    case CANCELLED = 'cancelled';
}
