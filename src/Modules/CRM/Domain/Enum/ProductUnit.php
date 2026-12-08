<?php

declare(strict_types=1);

namespace App\Modules\CRM\Domain\Enum;

/**
 * Unité de vente d'un article : à la pièce, au poids, au volume, à la longueur
 * ou à la surface (quincaillerie), au carton ou au lot.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
enum ProductUnit: string
{
    case UNIT = 'unit';
    case KG = 'kg';
    case G = 'g';
    case L = 'l';
    case M = 'm';
    case M2 = 'm2';
    case BOX = 'box';
    case PACK = 'pack';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $u) => $u->value, self::cases());
    }

    /** Unité mesurée (quantité décimale) plutôt que comptée. */
    public function isMeasured(): bool
    {
        return in_array($this, [self::KG, self::G, self::L, self::M, self::M2], true);
    }
}
