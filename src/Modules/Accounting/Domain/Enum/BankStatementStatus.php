<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Enum;

/**
 * Relevé bancaire : ouvert tant que ses lignes ne sont pas toutes rapprochées.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum BankStatementStatus: string
{
    case OPEN = 'open';
    case CLOSED = 'closed';
}
