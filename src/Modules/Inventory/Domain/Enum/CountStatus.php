<?php

declare(strict_types=1);

namespace App\Modules\Inventory\Domain\Enum;

/**
 * État d'un inventaire physique.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum CountStatus: string
{
    case DRAFT = 'draft';
    case VALIDATED = 'validated';
    case CANCELLED = 'cancelled';
}
