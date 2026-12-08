<?php

declare(strict_types=1);

namespace App\Modules\Agenda\Domain\Enum;

/**
 * Réponse d'un participant à une invitation.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum AttendeeStatus: string
{
    case NEEDS_ACTION = 'needs_action';
    case ACCEPTED = 'accepted';
    case TENTATIVE = 'tentative';
    case DECLINED = 'declined';
}
