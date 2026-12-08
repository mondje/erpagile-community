<?php

declare(strict_types=1);

namespace App\Modules\Pos\Domain\Enum;

/**
 * Origine d'un encaissement : vente au comptoir de la caisse, ou module qui
 * encaisse par elle (restaurant, billetterie…). Sert aux libellés et aux
 * statistiques ; la colonne reste une chaîne pour accueillir de nouveaux modules.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum PaymentSource: string
{
    case POS = 'pos';
    case RESTAURANT = 'restaurant';
    case HOTEL = 'hotel';
    case TICKETING = 'ticketing';
    case RETAIL = 'retail';
}
