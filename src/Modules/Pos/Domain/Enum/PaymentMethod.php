<?php

declare(strict_types=1);

namespace App\Modules\Pos\Domain\Enum;

/**
 * Mode d'encaissement en caisse.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum PaymentMethod: string
{
    case CASH = 'cash';
    case CARD = 'card';
    case MOBILE_MONEY = 'mobile_money';
    case CHEQUE = 'cheque';
    case VOUCHER = 'voucher';
    case BANK_TRANSFER = 'bank_transfer';

    /** Seules les espèces passent par le tiroir : rendu de monnaie et comptage. */
    public function isCash(): bool
    {
        return self::CASH === $this;
    }
}
