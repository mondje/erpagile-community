<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Domain\Enum;

/**
 * Contrat de facturation récurrente : brouillon (en préparation), actif
 * (factures émises à chaque échéance), suspendu, terminé (date de fin passée
 * ou arrêt).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum RecurringStatus: string
{
    case DRAFT = 'draft';
    case ACTIVE = 'active';
    case PAUSED = 'paused';
    case ENDED = 'ended';
}
