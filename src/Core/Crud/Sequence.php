<?php

declare(strict_types=1);

namespace App\Core\Crud;

use App\Entity\Company;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Numérotation des documents par société : PO-2026-0001, FAC-2026-0002….
 *
 * Compter les lignes pour en déduire le numéro suivant redonnait un numéro déjà
 * attribué dès qu'un document était supprimé. On part du plus grand numéro
 * existant pour le préfixe, ce qui garantit une suite croissante sans trou
 * réutilisé. L'index unique (numéro, société) des tables protège en dernier
 * ressort contre deux créations simultanées.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Sequence
{
    /**
     * @param class-string $entityClass
     */
    public static function next(EntityManagerInterface $em, string $entityClass, string $field, ?Company $company, string $prefix, bool $yearly = true, int $padding = 4): string
    {
        $base = $yearly ? sprintf('%s-%s-', $prefix, date('Y')) : $prefix.'-';

        $qb = $em->createQueryBuilder()
            ->select(sprintf('e.%s', $field))
            ->from($entityClass, 'e')
            ->where(sprintf('e.%s LIKE :base', $field))
            ->setParameter('base', $base.'%')
            ->orderBy(sprintf('e.%s', $field), 'DESC')
            ->setMaxResults(1);

        if (null !== $company) {
            $qb->andWhere('e.company = :company')->setParameter('company', $company);
        }

        $last = $qb->getQuery()->getOneOrNullResult();
        $number = $last ? (int) substr((string) $last[$field], strlen($base)) : 0;

        return $base.str_pad((string) ($number + 1), $padding, '0', STR_PAD_LEFT);
    }
}
