<?php

declare(strict_types=1);

namespace App\Modules\Discuss\Domain\Enum;

/**
 * Rôle d'un membre dans un canal : propriétaire (gère le canal et ses membres) ou membre.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum MemberRole: string
{
    case OWNER = 'owner';
    case MEMBER = 'member';
}
