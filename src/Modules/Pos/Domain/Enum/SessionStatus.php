<?php

declare(strict_types=1);

namespace App\Modules\Pos\Domain\Enum;

/**
 * État d'une session de caisse : ouverte, fermée (comptée), comptabilisée.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum SessionStatus: string
{
    case OPEN = 'open';
    case CLOSED = 'closed';
    case POSTED = 'posted';
}
