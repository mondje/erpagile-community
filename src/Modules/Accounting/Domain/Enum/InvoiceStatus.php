<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum InvoiceStatus: string
{
    case DRAFT = 'draft';
    case POSTED = 'posted';
    case PAID = 'paid';
    case CANCELLED = 'cancelled';
}
