<?php

declare(strict_types=1);

namespace App\Doctrine\Type;

use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Types\DecimalType;

/**
 * Stocké en NUMERIC(p,s), manipulé en float.
 *
 * Un montant ne doit pas être stocké en virgule flottante binaire : DOUBLE
 * PRECISION fait dériver les cumuls, et c'est ce que produisait Types::FLOAT.
 * Types::DECIMAL corrige le stockage mais rend une chaîne à l'hydratation, si
 * bien que les propriétés typées float devenaient invalides aux yeux de
 * doctrine:schema:validate — on échangeait un écart de schéma contre un écart
 * de mapping.
 *
 * Ce type conserve la déclaration SQL de DECIMAL et convertit en float à la
 * lecture. Les propriétés des entités restent typées float, et l'API continue
 * donc de servir des nombres et non des chaînes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class NumericFloatType extends DecimalType
{
    public const NAME = 'numeric_float';

    public function getName(): string
    {
        return self::NAME;
    }

    public function convertToPHPValue(mixed $value, AbstractPlatform $platform): ?float
    {
        return null === $value ? null : (float) $value;
    }

    /**
     * Une colonne NUMERIC introspectée depuis PostgreSQL est indistinguable d'un
     * DECIMAL ordinaire : sans ce repère inscrit en commentaire de colonne, le
     * comparateur de schéma voit un écart à chaque exécution et propose un
     * ALTER TYPE qui ne change rien.
     */
    public function requiresSQLCommentHint(AbstractPlatform $platform): bool
    {
        return true;
    }
}
