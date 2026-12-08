<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Domain\Enum;

/**
 * Visibilité d'un événement pour les collègues qui n'y participent pas :
 * public (détails visibles) ou privé (affiché « Occupé »).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum Privacy: string
{
    case PUBLIC = 'public';
    case PRIVATE = 'private';
}
