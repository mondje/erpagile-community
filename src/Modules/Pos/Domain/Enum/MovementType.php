<?php

declare(strict_types=1);

namespace App\Modules\Pos\Domain\Enum;

/**
 * Mouvement d'espèces hors vente : apport de fonds, retrait (remise en banque), dépense payée en caisse.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum MovementType: string
{
    case DEPOSIT = 'deposit';
    case WITHDRAWAL = 'withdrawal';
    case EXPENSE = 'expense';

    /** Le mouvement fait-il entrer des espèces dans le tiroir ? */
    public function isInflow(): bool
    {
        return self::DEPOSIT === $this;
    }
}
