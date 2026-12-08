<?php

declare(strict_types=1);

namespace App\Core\Dashboard;

use App\Core\Localization\Localization;
use App\Entity\Company;
use Doctrine\DBAL\Connection;

/**
 * Conversion SQL d'un montant vers la devise de la société, pour les
 * tableaux de bord : un total ne mélange jamais deux devises.
 *
 * Cours retenu pour chaque devise : le dernier cours saisi en Comptabilité
 * (table des cours, si le module est installé), sinon la parité fixe du pack
 * pays. Un montant dans une devise sans cours n'est pas compté (expression
 * NULL, ignorée par SUM) et sa devise est signalée par missing().
 *
 * Les factures portent leur propre cours : leur tableau de bord l'utilise
 * directement plutôt que cette classe.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class CompanyCurrency
{
    /** @var array<string, float> */
    private array $rates = [];

    /** @var array<string, true> */
    private array $missing = [];

    private string $home;

    public function __construct(private readonly Connection $db, private readonly ?Company $company)
    {
        $this->home = strtoupper(Localization::currency($company));
        foreach (Localization::forCompany($company)['fixed_rates'] ?? [] as $currency => $rate) {
            if (is_numeric($rate)) {
                $this->rates[strtoupper((string) $currency)] = (float) $rate;
            }
        }
        if ($company && $db->createSchemaManager()->tablesExist(['acc_exchange_rates'])) {
            $rows = $db->fetchAllAssociative(
                'SELECT DISTINCT ON (currency) currency, rate FROM acc_exchange_rates
                  WHERE company_id = :company AND (rate_date IS NULL OR rate_date <= CURRENT_DATE)
                  ORDER BY currency, rate_date DESC NULLS LAST',
                ['company' => (string) $company->getId()]
            );
            foreach ($rows as $row) {
                $this->rates[strtoupper((string) $row['currency'])] = (float) $row['rate'];
            }
        }
    }

    public function home(): string
    {
        return $this->home;
    }

    /**
     * Expression SQL du montant converti. Les devises présentes dans la table
     * sont relevées pour signaler celles qui n'ont pas de cours.
     *
     * @param string $amount   expression du montant (ex. « o.subtotal »)
     * @param string $currency colonne de la devise (NULL ou vide = devise de la société)
     * @param string $table    table interrogée, pour relever les devises sans cours
     */
    public function sql(string $amount, string $currency, string $table, string $where = '1 = 1', array $params = []): string
    {
        $column = preg_replace('/^\w+\./', '', $currency);
        foreach ($this->db->fetchFirstColumn("SELECT DISTINCT UPPER({$column}) FROM {$table} WHERE {$where} AND {$column} IS NOT NULL AND {$column} <> ''", $params) as $code) {
            $code = (string) $code;
            if ($code !== $this->home && !isset($this->rates[$code])) {
                $this->missing[$code] = true;
            }
        }

        $home = $this->quote($this->home);
        $cases = '';
        foreach ($this->rates as $code => $rate) {
            if ($code !== $this->home) {
                $cases .= sprintf(' WHEN %s THEN %F', $this->quote($code), $rate);
            }
        }

        return "({$amount}) * (CASE COALESCE(NULLIF(UPPER({$currency}), ''), {$home}) WHEN {$home} THEN 1{$cases} ELSE NULL END)";
    }

    /** @return list<string> devises rencontrées sans cours connu */
    public function missing(): array
    {
        $codes = array_keys($this->missing);
        sort($codes);

        return $codes;
    }

    private function quote(string $code): string
    {
        return "'".preg_replace('/[^A-Z]/', '', $code)."'";
    }
}
