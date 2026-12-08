<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Enum;

/**
 * Ligne de relevé : à rapprocher, rapprochée d'écritures, ou écartée (doublon, ligne d'information).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum BankLineStatus: string
{
    case UNMATCHED = 'unmatched';
    case MATCHED = 'matched';
    case IGNORED = 'ignored';
}
