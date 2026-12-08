<?php

declare(strict_types=1);

namespace App\Core\Import;

/**
 * Conversion d'une cellule en valeur de champ, selon le type déclaré par le
 * formulaire du moteur. Tolère les saisies d'un tableur français ou anglais :
 * « 1 234,50 », « 1.234,50 », « 1,234.50 », « 31/12/2026 », « oui », un libellé
 * d'énumération plutôt que son code….
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ValueConverter
{
    /**
     * @param array<string, mixed> $field champ normalisé (type, options…)
     *
     * @return array{0: mixed, 1: ?string} [valeur, clé d'erreur (validators) ou null]
     */
    public static function convert(array $field, string $raw): array
    {
        $raw = trim($raw);

        return match ($field['type']) {
            'number', 'currency', 'range' => self::number($raw),
            'date' => self::date($raw),
            'datetime' => self::datetime($raw),
            'time' => preg_match('/^([01]?\d|2[0-3])[:hH]([0-5]\d)/', $raw, $m) ? [sprintf('%02d:%s', $m[1], $m[2]), null] : [null, 'import.value.time'],
            'month' => self::month($raw),
            'boolean' => self::boolean($raw),
            'select' => self::option($field, $raw),
            'tags' => [array_values(array_filter(array_map('trim', preg_split('/[;,|]/', $raw) ?: []), static fn (string $t) => '' !== $t)), null],
            'weekdays' => self::weekdays($raw),
            default => [$raw, null],
        };
    }

    /** @return array{0: ?float, 1: ?string} */
    public static function number(string $raw): array
    {
        $value = str_replace(["\u{00A0}", "\u{202F}", ' ', "'"], '', $raw);
        $value = (string) preg_replace('/[^\d,.\-+eE]/u', '', $value);
        if ('' === $value) {
            return [null, 'import.value.number'];
        }
        $comma = strrpos($value, ',');
        $dot = strrpos($value, '.');
        if (false !== $comma && false !== $dot) {
            // Le dernier séparateur est le séparateur décimal.
            $value = $comma > $dot ? str_replace(['.', ','], ['', '.'], $value) : str_replace(',', '', $value);
        } elseif (false !== $comma) {
            // Une virgule seule : décimale, sauf « 1,234,567 » (milliers).
            $value = substr_count($value, ',') > 1 ? str_replace(',', '', $value) : str_replace(',', '.', $value);
        } elseif (false !== $dot && substr_count($value, '.') > 1) {
            $value = str_replace('.', '', $value);
        }

        return is_numeric($value) ? [(float) $value, null] : [null, 'import.value.number'];
    }

    /** @return array{0: ?string, 1: ?string} */
    public static function date(string $raw): array
    {
        $raw = trim(explode(' ', str_replace('T', ' ', $raw))[0]);
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})[-\/.](\d{1,2})$/', $raw, $m)) {
            [$y, $mo, $d] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[-\/.](\d{1,2})[-\/.](\d{2,4})$/', $raw, $m)) {
            // Jour d'abord (usage francophone).
            [$d, $mo, $y] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if ($y < 100) {
                $y += $y < 70 ? 2000 : 1900;
            }
        } elseif (preg_match('/^\d{5}(\.\d+)?$/', $raw)) {
            // Numéro de série Excel resté en texte.
            $date = (new \DateTimeImmutable('1899-12-30'))->modify('+'.(int) $raw.' days');

            return [$date->format('Y-m-d'), null];
        } else {
            return [null, 'import.value.date'];
        }

        return checkdate($mo, $d, $y) ? [sprintf('%04d-%02d-%02d', $y, $mo, $d), null] : [null, 'import.value.date'];
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function datetime(string $raw): array
    {
        [$date, $error] = self::date($raw);
        if (null !== $error) {
            return [null, 'import.value.date'];
        }
        $time = preg_match('/(\d{1,2})[:hH](\d{2})/', (string) substr($raw, 6), $m) ? sprintf('%02d:%s', $m[1], $m[2]) : '00:00';

        return [$date.'T'.$time, null];
    }

    /** @return array{0: ?string, 1: ?string} */
    private static function month(string $raw): array
    {
        if (preg_match('/^(\d{4})[-\/.](\d{1,2})$/', $raw, $m) || preg_match('/^(\d{1,2})[-\/.](\d{4})$/', $raw, $n)) {
            [$y, $mo] = isset($m[1]) ? [(int) $m[1], (int) $m[2]] : [(int) $n[2], (int) $n[1]];
            if ($mo >= 1 && $mo <= 12) {
                return [sprintf('%04d-%02d', $y, $mo), null];
            }
        }
        [$date, $error] = self::date($raw);

        return null === $error ? [substr((string) $date, 0, 7), null] : [null, 'import.value.month'];
    }

    /** @return array{0: ?bool, 1: ?string} */
    public static function boolean(string $raw): array
    {
        $value = self::normalize($raw);

        return match (true) {
            in_array($value, ['1', 'oui', 'o', 'yes', 'y', 'vrai', 'true', 'x', 'actif', 'active'], true) => [true, null],
            in_array($value, ['0', 'non', 'n', 'no', 'faux', 'false', 'inactif', 'inactive', '-'], true) => [false, null],
            default => [null, 'import.value.boolean'],
        };
    }

    /**
     * Choix d'une liste : code ou libellé (sans casse ni accents).
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function option(array $field, string $raw): array
    {
        $options = $field['options'] ?? [];
        if ([] === $options) {
            return [$raw, null];
        }
        $needle = self::normalize($raw);
        foreach ($options as $option) {
            $names = [(string) $option['value'], (string) $option['label'], ...($option['aliases'] ?? [])];
            if (in_array($needle, array_map(self::normalize(...), $names), true)) {
                return [(string) $option['value'], null];
            }
        }

        return [null, 'import.value.option'];
    }

    /** @return array{0: ?string, 1: ?string} jours ISO « 6,7 » (chiffres ou noms) */
    private static function weekdays(string $raw): array
    {
        $names = ['lun' => 1, 'mar' => 2, 'mer' => 3, 'jeu' => 4, 'ven' => 5, 'sam' => 6, 'dim' => 7, 'mon' => 1, 'tue' => 2, 'wed' => 3, 'thu' => 4, 'fri' => 5, 'sat' => 6, 'sun' => 7];
        $days = [];
        foreach (preg_split('/[\s;,|]+/', self::normalize($raw)) ?: [] as $part) {
            if ('' === $part) {
                continue;
            }
            $day = ctype_digit($part) ? (int) $part : ($names[substr($part, 0, 3)] ?? 0);
            if ($day < 1 || $day > 7) {
                return [null, 'import.value.weekdays'];
            }
            $days[$day] = $day;
        }
        ksort($days);

        return [implode(',', $days), null];
    }

    /** Minuscules sans accents ni espaces superflus : comparaison tolérante. */
    public static function normalize(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $ascii = \Normalizer::normalize($value, \Normalizer::FORM_D);

        return (string) preg_replace(['/\p{Mn}/u', '/\s+/u'], ['', ' '], false === $ascii ? $value : $ascii);
    }
}
