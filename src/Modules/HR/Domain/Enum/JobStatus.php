<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum JobStatus: string
{
    case OPEN = 'open';
    case ON_HOLD = 'on_hold';
    case CLOSED = 'closed';
}
