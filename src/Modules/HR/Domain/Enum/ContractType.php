<?php

declare(strict_types=1);

namespace App\Modules\HR\Domain\Enum;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum ContractType: string
{
    case PERMANENT = 'permanent';
    case FIXED_TERM = 'fixed_term';
    case INTERNSHIP = 'internship';
    case APPRENTICESHIP = 'apprenticeship';
    case FREELANCE = 'freelance';
}
