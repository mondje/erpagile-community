<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum PurchaseOrderStatus: string
{
    case DRAFT = 'draft';
    case SENT = 'sent';
    case CONFIRMED = 'confirmed';
    case RECEIVED = 'received';
    case CANCELLED = 'cancelled';
}
