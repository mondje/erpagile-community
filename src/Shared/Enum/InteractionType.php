<?php

namespace App\Shared\Enum;

enum InteractionType: string
{
    case CALL = 'call';
    case EMAIL = 'email';
    case MEETING = 'meeting';
    case NOTE = 'note';
    case TASK = 'task';
}
