<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Core\Localization\Localization;
use App\Entity\Company;
use App\Modules\Accounting\Domain\Entity\ExchangeRate;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Cours de change d'une société : unités de la devise de la société pour une
 * unité d'une devise étrangère, à une date.
 *
 * Ordre de recherche : même devise (1), dernier cours saisi à la date ou avant,
 * parité fixe déclarée par le pack du pays (`fixed_rates`, franc CFA / euro).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ExchangeRates
{
    public const MISSING = 'accounting.fx.rate_missing';

    public static function rate(EntityManagerInterface $em, ?Company $company, string $currency, \DateTimeInterface $date): ?float
    {
        $currency = strtoupper($currency);
        $home = Localization::currency($company);
        if ('' === $currency || $currency === $home) {
            return 1.0;
        }

        /** @var ExchangeRate|null $rate */
        $rate = $em->createQueryBuilder()->select('r')->from(ExchangeRate::class, 'r')
            ->where('r.company = :company AND r.currency = :currency AND r.rateDate <= :date')
            ->setParameter('company', $company)->setParameter('currency', $currency)->setParameter('date', $date->format('Y-m-d'))
            ->orderBy('r.rateDate', 'DESC')->setMaxResults(1)
            ->getQuery()->getOneOrNullResult();
        if ($rate) {
            return $rate->getRate();
        }

        $fixed = Localization::forCompany($company)['fixed_rates'][$currency] ?? null;

        return is_numeric($fixed) ? (float) $fixed : null;
    }

    /** Montant converti dans la devise de la société, arrondi à ses décimales. */
    public static function convert(?Company $company, float $amount, float $rate): float
    {
        return round($amount * $rate, Localization::decimals(Localization::currency($company)));
    }
}
