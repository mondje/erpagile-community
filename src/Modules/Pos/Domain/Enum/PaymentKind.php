<?php

declare(strict_types=1);

namespace App\Modules\Pos\Domain\Enum;

/**
 * Nature d'un encaissement : vente ou remboursement.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum PaymentKind: string
{
    case SALE = 'sale';
    case REFUND = 'refund';
}
