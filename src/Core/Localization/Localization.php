<?php

declare(strict_types=1);

namespace App\Core\Localization;

use App\Entity\Company;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;

/**
 * Packs pays : ce qui distingue une société ivoirienne d'une société
 * sénégalaise ou française, décrit en données dans `localization/`.
 *
 *   localization/{pays}/country.php    devise, langue, référentiel comptable,
 *                                      taxes, identifiants légaux
 *   localization/{pays}/payroll.php    régime de paie (paramètres, rubriques)
 *   localization/_frameworks/{ref}.php plan comptable, journaux, comptes par rôle
 *
 * Le code métier ne cite ni pays, ni numéro de compte, ni sigle : il demande
 * « le compte clients » ou « le libellé de l'identifiant fiscal » pour une
 * société, et le pack de son pays répond. Ajouter un pays revient à ajouter
 * un dossier.
 *
 * Sans dépendance de service : les Installers des modules, instanciés avec
 * `new`, s'en servent aussi.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Localization
{
    /**
     * Pays retenu pour une société dont le pays n'est pas renseigné (bases
     * antérieures aux packs). Les sociétés créées depuis ont toujours un pays.
     */
    public const FALLBACK_COUNTRY = 'CI';

    /** @var array<string, array<string, mixed>|null> */
    private static array $cache = [];

    public static function directory(): string
    {
        return \dirname(__DIR__, 3).'/localization';
    }

    /** @return list<string> codes ISO 3166-1 alpha-2 (majuscules) des pays disposant d'un pack */
    public static function countries(): array
    {
        $codes = [];
        foreach (glob(self::directory().'/*/country.php') ?: [] as $file) {
            $code = strtoupper(basename(\dirname($file)));
            if (2 === strlen($code)) {
                $codes[] = $code;
            }
        }
        sort($codes);

        return $codes;
    }

    public static function has(?string $country): bool
    {
        return null !== self::country($country);
    }

    /** @return array<string, mixed>|null */
    public static function country(?string $country): ?array
    {
        $code = self::normalize($country);

        return '' === $code ? null : self::file(strtolower($code).'/country.php');
    }

    /** Code du pays d'une société, ramené à un pays disposant d'un pack. */
    public static function countryCode(?Company $company): string
    {
        $code = self::normalize($company?->getCountryCode());

        return self::has($code) ? $code : self::FALLBACK_COUNTRY;
    }

    /** @return array<string, mixed> */
    public static function forCompany(?Company $company): array
    {
        return self::country(self::countryCode($company)) ?? [];
    }

    /**
     * Certification électronique des factures du pays de la société
     * (`localization/{pays}/einvoice.php`), ou null si le pays n'en a pas.
     *
     * @return array<string, mixed>|null
     */
    public static function einvoice(?Company $company): ?array
    {
        $country = strtolower(self::countryCode($company));

        return '' === $country ? null : self::file($country.'/einvoice.php');
    }

    /** @return array<string, mixed>|null */
    public static function framework(?string $code): ?array
    {
        $code = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string) $code) ?? '');

        return '' === $code ? null : self::file('_frameworks/'.$code.'.php');
    }

    /** @return array<string, mixed> référentiel comptable du pays de la société */
    public static function frameworkFor(?Company $company): array
    {
        return self::framework((string) (self::forCompany($company)['framework'] ?? '')) ?? [];
    }

    /**
     * Structure des états financiers du référentiel de la société (postes du
     * bilan et du compte de résultat, libellés) :
     * localization/_frameworks/{ref}.statements.php. [] si le référentiel n'en décrit pas.
     *
     * @return array<string, mixed>
     */
    public static function statementsFor(?Company $company): array
    {
        $code = strtolower(preg_replace('/[^a-z0-9_]/i', '', (string) (self::forCompany($company)['framework'] ?? '')) ?? '');

        return '' === $code ? [] : (self::file('_frameworks/'.$code.'.statements.php') ?? []);
    }

    /**
     * Numéro du compte qui tient un rôle (clients, TVA collectée…) dans le
     * référentiel du pays de la société. Une valeur qui n'est pas un rôle
     * connu est prise pour un numéro de compte et rendue telle quelle.
     */
    public static function account(?Company $company, string $role): string
    {
        return (string) (self::frameworkFor($company)['roles'][$role] ?? $role);
    }

    /** Devise de la société : la sienne, sinon celle de son pays. */
    public static function currency(?Company $company): string
    {
        $currency = $company?->getCurrency();

        return $currency ?: (string) (self::forCompany($company)['currency'] ?? 'USD');
    }

    /** Langue des données de référence créées pour la société (plan, journaux…). */
    public static function language(?Company $company): string
    {
        return (string) (self::forCompany($company)['language'] ?? 'en');
    }

    /**
     * Libellé d'un identifiant légal (`taxId`, `tradeRegister`, `taxRegime`)
     * pour le pays de la société, ou null si le pays ne le définit pas.
     *
     * @param 'label'|'short'|'placeholder' $form
     */
    public static function legal(?Company $company, string $field, string $locale, string $form = 'label'): ?string
    {
        $legal = self::forCompany($company)['legal'][$field] ?? null;
        if (!is_array($legal)) {
            return null;
        }

        return self::text($legal[$form] ?? ('short' === $form ? ($legal['label'] ?? null) : null), $locale);
    }

    /** Nom d'un pays dans la langue demandée. */
    public static function countryName(string $country, string $locale): string
    {
        $code = self::normalize($country);

        try {
            return Countries::getName($code, self::language2($locale));
        } catch (\Throwable) {
            return $code;
        }
    }

    /**
     * Pays proposés à l'installation et à la création d'une société.
     *
     * @return list<array{code: string, name: string, currency: string, framework: string|null, payroll: bool}>
     */
    public static function catalog(string $locale): array
    {
        $catalog = [];
        foreach (self::countries() as $code) {
            $pack = self::country($code) ?? [];
            $catalog[] = [
                'code' => $code,
                'name' => self::countryName($code, $locale),
                'currency' => (string) ($pack['currency'] ?? ''),
                'framework' => isset($pack['framework']) ? (string) $pack['framework'] : null,
                'payroll' => is_file(self::directory().'/'.strtolower($code).'/payroll.php'),
            ];
        }
        // Ordre alphabétique de la langue (« Bénin » avant « Burkina Faso »).
        $collator = class_exists(\Collator::class) ? new \Collator($locale) : null;
        usort($catalog, static fn (array $a, array $b): int => $collator ? (int) $collator->compare($a['name'], $b['name']) : strcmp($a['name'], $b['name']));

        return $catalog;
    }

    /**
     * Devises proposées dans les formulaires : celles des packs, les grandes
     * devises de règlement international et celle de la société.
     *
     * @return array<string, string> code ISO 4217 => « XOF — Franc CFA (BCEAO) »
     */
    public static function currencies(string $locale, ?Company $company = null): array
    {
        $codes = ['USD', 'EUR', 'GBP', 'CHF', 'CAD', 'CNY', 'JPY', 'AED'];
        foreach (self::countries() as $country) {
            $codes[] = (string) (self::country($country)['currency'] ?? '');
        }
        if ($company) {
            $codes[] = self::currency($company);
        }

        $options = [];
        foreach (array_unique(array_filter($codes)) as $code) {
            try {
                $options[$code] = $code.' — '.Currencies::getName($code, self::language2($locale));
            } catch (\Throwable) {
                $options[$code] = $code;
            }
        }
        ksort($options);

        // La devise de la société en tête : c'est le choix le plus fréquent.
        if ($company && isset($options[$own = self::currency($company)])) {
            $options = [$own => $options[$own]] + $options;
        }

        return $options;
    }

    /** Nombre de décimales d'usage d'une devise (0 pour le franc CFA, 2 pour l'euro). */
    public static function decimals(string $currency): int
    {
        try {
            return Currencies::getFractionDigits(strtoupper($currency));
        } catch (\Throwable) {
            return 2;
        }
    }

    public static function isCurrency(?string $currency): bool
    {
        return null !== $currency && Currencies::exists(strtoupper($currency));
    }

    /** Valeur d'un pack éventuellement traduite : chaîne, ou carte {fr, en…}. */
    public static function text(mixed $value, string $locale): ?string
    {
        if (is_array($value)) {
            $language = self::language2($locale);

            return (string) ($value[$language] ?? $value['en'] ?? $value['fr'] ?? reset($value));
        }

        return null === $value ? null : (string) $value;
    }

    public static function normalize(?string $country): string
    {
        return strtoupper(preg_replace('/[^a-z]/i', '', (string) $country) ?? '');
    }

    /** Vide le cache des fichiers (tests, rechargement d'un pack). */
    public static function reset(): void
    {
        self::$cache = [];
    }

    private static function language2(string $locale): string
    {
        return strtolower(substr($locale, 0, 2)) ?: 'en';
    }

    /** @return array<string, mixed>|null */
    private static function file(string $relative): ?array
    {
        $path = self::directory().'/'.$relative;

        if (!array_key_exists($path, self::$cache)) {
            $data = is_file($path) ? require $path : null;
            self::$cache[$path] = is_array($data) ? $data : null;
        }

        return self::$cache[$path];
    }
}
