<?php

declare(strict_types=1);

namespace App\Shared\Enum;

/**
 * Nature d'une activité planifiée sur une fiche (fil d'activité).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum ActivityKind: string
{
    case TODO = 'todo';
    case CALL = 'call';
    case MEETING = 'meeting';
    case EMAIL = 'email';
    case DEADLINE = 'deadline';
}
