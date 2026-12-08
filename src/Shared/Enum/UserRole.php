<?php

namespace App\Shared\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum UserRole: string
{
    case ADMIN = 'ROLE_ADMIN';
    case USER = 'ROLE_USER';
    case MANAGER = 'ROLE_MANAGER';
    case STAFF = 'ROLE_STAFF';
}
