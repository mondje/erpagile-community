<?php

declare(strict_types=1);

namespace App\Core\Dashboard;

use App\Controller\AbstractController;
use App\Core\View\EnumLabelResolver;
use App\Entity\Company;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;

/**
 * Socle des tableaux de bord de module : requêtes d'agrégat bornées à la
 * société active, séries prêtes pour les widgets (label/value), libellés
 * d'énumération traduits et séries mensuelles.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
abstract class AbstractDashboardController extends AbstractController
{
    private ?string $company = null;
    private ?Company $companyEntity = null;
    private Connection $db;
    private ?CompanyCurrency $currency = null;

    /** À appeler en tête d'action : fixe la connexion et la société. */
    protected function boot(Request $request, EntityManagerInterface $em): void
    {
        $this->db = $em->getConnection();
        $this->currency = null;
        try {
            $this->companyEntity = $this->resolveCompanyOrThrow($request, $em);
            $this->company = (string) $this->companyEntity->getId();
        } catch (BadRequestHttpException) {
            $this->company = null;
            $this->companyEntity = null;
        }
    }

    /**
     * Montant converti dans la devise de la société (voir CompanyCurrency).
     *
     * @param string $table table sans alias portant la colonne de devise
     */
    protected function money(string $amount, string $currencyColumn, string $table): string
    {
        return $this->currency()->sql($amount, $currencyColumn, $table, $this->scope(), $this->params([]));
    }

    /**
     * Devise des montants et devises ignorées faute de cours, à joindre à la
     * réponse sous la clé « currency ».
     *
     * @return array{code: string, missingRates: list<string>}
     */
    protected function currencyInfo(): array
    {
        return ['code' => $this->currency()->home(), 'missingRates' => $this->currency()->missing()];
    }

    private function currency(): CompanyCurrency
    {
        return $this->currency ??= new CompanyCurrency($this->db, $this->companyEntity);
    }

    /** Condition société pour un alias de table ('' = sans alias). */
    protected function scope(string $alias = ''): string
    {
        return null === $this->company ? '1 = 1' : ($alias ? $alias.'.' : '').'company_id = :company';
    }

    /** @param array<string, mixed> $params */
    protected function scalar(string $sql, array $params = []): float
    {
        return (float) $this->db->fetchOne($sql, $this->params($params));
    }

    /**
     * @param array<string, mixed> $params
     *
     * @return list<array{label: string, value: float}>
     */
    protected function series(string $sql, array $params = []): array
    {
        return array_map(
            static fn (array $row) => ['label' => (string) ($row['label'] ?? ''), 'value' => (float) $row['value']],
            $this->db->fetchAllAssociative($sql, $this->params($params))
        );
    }

    /**
     * Série par valeur d'énumération, dans l'ordre de l'énumération, avec ses libellés traduits.
     * La requête renvoie les colonnes k (valeur) et value.
     *
     * @param array<string, mixed> $params
     *
     * @return list<array{key: string, label: string, value: float}>
     */
    protected function enumSeries(EnumLabelResolver $labels, string $enum, string $sql, Request $request, array $params = [], array $skip = []): array
    {
        $counts = [];
        foreach ($this->db->fetchAllAssociative($sql, $this->params($params)) as $row) {
            $counts[(string) $row['k']] = (float) $row['value'];
        }
        $out = [];
        foreach ($labels->labels($enum, $request->getLocale()) as $key => $label) {
            if (!in_array($key, $skip, true)) {
                $out[] = ['key' => $key, 'label' => $label, 'value' => $counts[$key] ?? 0.0];
            }
        }

        return $out;
    }

    /**
     * Total par mois sur les N derniers mois (mois sans valeur à zéro).
     * La requête reçoit :since et renvoie les colonnes m (YYYY-MM) et value.
     *
     * @return list<array{label: string, value: float}>
     */
    protected function monthly(string $sql, Request $request, int $months = 6): array
    {
        $since = new \DateTimeImmutable('first day of this month -'.($months - 1).' months');
        $values = [];
        foreach ($this->db->fetchAllAssociative($sql, $this->params(['since' => $since->format('Y-m-d')])) as $row) {
            $values[(string) $row['m']] = (float) $row['value'];
        }
        // Libellé de mois localisé (« oct. 26 ») quand intl est présent, sinon « 2026-10 ».
        $formatter = class_exists(\IntlDateFormatter::class)
            ? new \IntlDateFormatter($request->getLocale(), \IntlDateFormatter::NONE, \IntlDateFormatter::NONE, null, null, 'MMM yy')
            : null;
        $out = [];
        for ($i = 0; $i < $months; ++$i) {
            $month = $since->modify("+{$i} months");
            $out[] = ['label' => $formatter ? (string) $formatter->format($month) : $month->format('Y-m'), 'value' => $values[$month->format('Y-m')] ?? 0.0];
        }

        return $out;
    }

    protected function today(): string
    {
        return (new \DateTimeImmutable('today'))->format('Y-m-d');
    }

    /** @param array<string, mixed> $params */
    private function params(array $params): array
    {
        return null === $this->company ? $params : $params + ['company' => $this->company];
    }
}
