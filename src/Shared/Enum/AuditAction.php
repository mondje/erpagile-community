<?php

declare(strict_types=1);

namespace App\Shared\Enum;

/**
 * Nature d'une entrée du journal d'audit (voir App\Audit\AuditTrail).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum AuditAction: string
{
    case CREATE = 'create';
    case UPDATE = 'update';
    case DELETE = 'delete';
    case LOGIN = 'login';
    case LOGIN_FAILED = 'login_failed';
    case BACKUP = 'backup';
    case RESTORE = 'restore';
    case MAINTENANCE = 'maintenance';
    case IMPORT = 'import';
}
