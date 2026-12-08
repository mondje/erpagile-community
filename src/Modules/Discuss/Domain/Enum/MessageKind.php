<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Enum;

/**
 * Nature d'un message : écrit par un membre, ou note du système (arrivée, départ, renommage).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum MessageKind: string
{
    case COMMENT = 'comment';
    case SYSTEM = 'system';
}
