<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Core\Localization\Localization;
use App\Entity\Company;
use App\Modules\Accounting\Domain\Entity\FiscalYear;
use App\Modules\Accounting\Domain\Enum\FiscalYearStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Exercices d'une société et règle de verrouillage des écritures.
 *
 * Une écriture ne peut pas être validée à une date :
 * - antérieure ou égale à la fin d'un exercice clôturé (l'historique d'avant le
 *   premier exercice déclaré compris) ;
 * - antérieure ou égale à la date de verrouillage de son exercice.
 *
 * Le début d'exercice vient du pack pays (`fiscal_year_start`, « MM-JJ »),
 * le 1er janvier par défaut (obligatoire dans l'espace OHADA).
 *
 * Statique et sans dépendance de service, pour l'Installer.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class FiscalYears
{
    public const CLOSED = 'accounting.period.closed';
    public const LOCKED = 'accounting.period.locked';

    /** Clé d'erreur si la date est verrouillée pour la société, sinon null. */
    public static function lockViolation(EntityManagerInterface $em, ?Company $company, ?\DateTimeInterface $date): ?string
    {
        if (null === $company || null === $date) {
            return null;
        }
        $day = $date->format('Y-m-d');

        $closed = $em->createQueryBuilder()->select('COUNT(f.id)')->from(FiscalYear::class, 'f')
            ->where('f.company = :company AND f.status = :closed AND f.endDate >= :day')
            ->setParameter('company', $company)->setParameter('closed', FiscalYearStatus::CLOSED)->setParameter('day', $day)
            ->getQuery()->getSingleScalarResult();
        if ((int) $closed > 0) {
            return self::CLOSED;
        }

        $year = self::covering($em, $company, $date);
        if ($year?->getLockedUntil() && $day <= $year->getLockedUntil()->format('Y-m-d')) {
            return self::LOCKED;
        }

        return null;
    }

    public static function covering(EntityManagerInterface $em, Company $company, \DateTimeInterface $date): ?FiscalYear
    {
        return $em->createQueryBuilder()->select('f')->from(FiscalYear::class, 'f')
            ->where('f.company = :company AND f.startDate <= :day AND f.endDate >= :day')
            ->setParameter('company', $company)->setParameter('day', $date->format('Y-m-d'))
            ->setMaxResults(1)->getQuery()->getOneOrNullResult();
    }

    /**
     * Exercice couvrant la date ; créé, aux bornes du pays, s'il manque.
     * La création n'est pas persistée en base tant que l'appelant ne flushe pas.
     */
    public static function ensure(EntityManagerInterface $em, Company $company, ?\DateTimeInterface $date = null): FiscalYear
    {
        $date ??= new \DateTimeImmutable('today');
        if ($year = self::covering($em, $company, $date)) {
            return $year;
        }
        foreach ($em->getUnitOfWork()->getScheduledEntityInsertions() as $pending) {
            if ($pending instanceof FiscalYear && $pending->getCompany() === $company && $pending->contains($date)) {
                return $pending;
            }
        }

        [$start, $end] = self::bounds($company, $date);
        $year = (new FiscalYear())->setStartDate(\DateTime::createFromImmutable($start))->setEndDate(\DateTime::createFromImmutable($end))
            ->setName(self::name($start, $end));
        $year->setCompany($company);
        $em->persist($year);

        return $year;
    }

    /**
     * Bornes de l'exercice qui contient la date, selon le début d'exercice du pays.
     *
     * @return array{0: \DateTimeImmutable, 1: \DateTimeImmutable}
     */
    public static function bounds(?Company $company, \DateTimeInterface $date): array
    {
        $startDay = (string) (Localization::forCompany($company)['fiscal_year_start'] ?? '01-01');
        if (!preg_match('/^(\d{2})-(\d{2})$/', $startDay, $m)) {
            $m = [null, '01', '01'];
        }
        $start = new \DateTimeImmutable(sprintf('%s-%s-%s', $date->format('Y'), $m[1], $m[2]));
        if ($start > \DateTimeImmutable::createFromInterface($date)->setTime(0, 0)) {
            $start = $start->modify('-1 year');
        }

        return [$start, $start->modify('+1 year -1 day')];
    }

    /** « 2026 » pour un exercice civil, « 2025-2026 » sinon. */
    public static function name(\DateTimeInterface $start, \DateTimeInterface $end): string
    {
        return $start->format('Y') === $end->format('Y') ? $start->format('Y') : $start->format('Y').'-'.$end->format('Y');
    }
}
