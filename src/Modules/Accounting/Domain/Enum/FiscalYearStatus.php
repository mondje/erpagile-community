<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum FiscalYearStatus: string
{
    case OPEN = 'open';
    case CLOSED = 'closed';
}
