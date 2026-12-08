<?php

namespace App\Shared\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum UserType: string
{
    case ADMIN = 'admin';
    case USER = 'user';
    case GUEST = 'guest';
}
