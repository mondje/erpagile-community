<?php

declare(strict_types=1);

namespace App\Core\Import;

/**
 * Lecture d'un fichier à importer : CSV (séparateur, encodage et guillemets
 * détectés) ou classeur Excel .xlsx (première feuille), sans bibliothèque
 * externe. Les dates Excel (numéros de série sous un format de date)
 * reviennent en AAAA-MM-JJ. Toutes les valeurs reviennent en chaînes.
 *
 * Le classeur est lu comme un fichier ZIP de XML : aucune macro, aucune
 * formule n'est évaluée (la valeur calculée gardée par Excel est reprise).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SpreadsheetReader
{
    public const MAX_ROWS = 5000;
    public const MAX_BYTES = 10 * 1024 * 1024;
    private const MAX_COLUMNS = 200;
    /** Taille maximale décompressée d'une partie du classeur (garde contre les bombes ZIP). */
    private const MAX_PART_BYTES = 80 * 1024 * 1024;

    /**
     * @return list<list<string>> lignes non vides, sans la limite de lignes dépassée
     *
     * @throws \InvalidArgumentException clé de traduction (validators) si le fichier est illisible
     */
    public static function read(string $path, string $originalName): array
    {
        if (!is_file($path) || filesize($path) > self::MAX_BYTES) {
            throw new \InvalidArgumentException('import.file.too_large');
        }
        $extension = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
        $rows = match ($extension) {
            'xlsx' => self::xlsx($path),
            'csv', 'txt', 'tsv' => self::csv((string) file_get_contents($path)),
            default => throw new \InvalidArgumentException('import.file.unsupported'),
        };

        $rows = array_values(array_filter($rows, static fn (array $row) => [] !== array_filter($row, static fn (string $cell) => '' !== trim($cell))));
        if ([] === $rows) {
            throw new \InvalidArgumentException('import.file.empty');
        }
        if (count($rows) > self::MAX_ROWS + 1) {
            throw new \InvalidArgumentException('import.file.too_many_rows');
        }

        // Toutes les lignes à la même largeur.
        $width = min(self::MAX_COLUMNS, max(array_map('count', $rows)));

        return array_map(static fn (array $row) => array_map(static fn (string $c) => trim($c), array_pad(array_slice($row, 0, $width), $width, '')), $rows);
    }

    /** @return list<list<string>> */
    public static function csv(string $content): array
    {
        // Encodage : UTF-8 (avec ou sans BOM), sinon Windows-1252 (Excel français).
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        } elseif (str_starts_with($content, "\xFF\xFE") || str_starts_with($content, "\xFE\xFF")) {
            $content = (string) mb_convert_encoding(substr($content, 2), 'UTF-8', str_starts_with($content, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE');
        } elseif (!mb_check_encoding($content, 'UTF-8')) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }

        $delimiter = self::delimiter($content);
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, $content);
        rewind($handle);
        $rows = [];
        while (false !== ($row = fgetcsv($handle, null, $delimiter, '"', ''))) {
            if ([null] === $row) {
                continue;
            }
            $rows[] = array_map(static fn ($cell) => (string) $cell, $row);
            if (count($rows) > self::MAX_ROWS + 1) {
                break;
            }
        }
        fclose($handle);

        return $rows;
    }

    /** Séparateur le plus fréquent et le plus régulier sur les premières lignes (hors guillemets). */
    private static function delimiter(string $content): string
    {
        $lines = array_slice(preg_split('/\R/', $content) ?: [], 0, 10);
        $best = ';';
        $bestScore = -1;
        foreach ([';', ',', "\t", '|'] as $candidate) {
            $counts = [];
            foreach ($lines as $line) {
                if ('' === trim($line)) {
                    continue;
                }
                $counts[] = substr_count((string) preg_replace('/"[^"]*"/', '', $line), $candidate);
            }
            if ([] === $counts || 0 === max($counts)) {
                continue;
            }
            // Fréquent et identique d'une ligne à l'autre.
            $score = min($counts) * 10 + (1 === count(array_unique($counts)) ? 5 : 0);
            if ($score > $bestScore) {
                [$best, $bestScore] = [$candidate, $score];
            }
        }

        return $best;
    }

    /** @return list<list<string>> */
    private static function xlsx(string $path): array
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($path, \ZipArchive::RDONLY)) {
            throw new \InvalidArgumentException('import.file.unreadable');
        }
        try {
            $sheetPath = self::firstSheetPath($zip);
            $strings = self::sharedStrings($zip);
            $dateStyles = self::dateStyles($zip);
            $xml = self::part($zip, $sheetPath);
            if (null === $xml) {
                throw new \InvalidArgumentException('import.file.unreadable');
            }

            $rows = [];
            $sheet = self::xmlElement($xml);
            foreach ($sheet->sheetData->row ?? [] as $row) {
                $cells = [];
                $next = 0;
                foreach ($row->c as $cell) {
                    $index = isset($cell['r']) ? self::columnIndex((string) $cell['r']) : $next;
                    $next = $index + 1;
                    if ($index >= self::MAX_COLUMNS) {
                        continue;
                    }
                    $cells[$index] = self::cellValue($cell, $strings, $dateStyles);
                }
                if ([] === $cells) {
                    $rows[] = [];
                    continue;
                }
                $line = array_fill(0, max(array_keys($cells)) + 1, '');
                foreach ($cells as $index => $value) {
                    $line[$index] = $value;
                }
                $rows[] = $line;
                if (count($rows) > self::MAX_ROWS + 1) {
                    break;
                }
            }

            return $rows;
        } finally {
            $zip->close();
        }
    }

    private static function cellValue(\SimpleXMLElement $cell, array $strings, array $dateStyles): string
    {
        $type = (string) ($cell['t'] ?? 'n');
        $raw = isset($cell->v) ? (string) $cell->v : '';

        return match ($type) {
            's' => $strings[(int) $raw] ?? '',
            'inlineStr' => self::richText($cell->is),
            'b' => '1' === $raw ? '1' : '0',
            'str', 'e' => $raw,
            default => ('' !== $raw && is_numeric($raw) && isset($dateStyles[(int) ($cell['s'] ?? -1)]))
                ? self::excelDate((float) $raw)
                : self::number($raw),
        };
    }

    /** Nombre tel qu'Excel l'écrit, sans les artefacts binaires (0.30000000000000004). */
    private static function number(string $raw): string
    {
        if ('' === $raw || !is_numeric($raw)) {
            return $raw;
        }
        $value = (float) $raw;
        if (floor($value) === $value && abs($value) < 1e15) {
            return (string) (int) $value;
        }

        return rtrim(rtrim(sprintf('%.10F', round($value, 10)), '0'), '.');
    }

    private static function excelDate(float $serial): string
    {
        // Calendrier 1900 d'Excel (le 29/02/1900 fictif est compté) : jour 25569 = 1970-01-01.
        $seconds = (int) round(($serial - 25569) * 86400);
        $date = (new \DateTimeImmutable('@'.$seconds))->setTimezone(new \DateTimeZone('UTC'));

        return $serial - floor($serial) > 0.00001 ? $date->format('Y-m-d H:i') : $date->format('Y-m-d');
    }

    private static function columnIndex(string $reference): int
    {
        $letters = (string) preg_replace('/[^A-Z]/', '', strtoupper($reference));
        $index = 0;
        foreach (str_split($letters) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return max(0, $index - 1);
    }

    private static function richText(?\SimpleXMLElement $node): string
    {
        if (null === $node) {
            return '';
        }
        if (isset($node->t)) {
            return (string) $node->t;
        }
        $text = '';
        foreach ($node->r ?? [] as $run) {
            $text .= (string) $run->t;
        }

        return $text;
    }

    /** @return list<string> */
    private static function sharedStrings(\ZipArchive $zip): array
    {
        $xml = self::part($zip, 'xl/sharedStrings.xml');
        if (null === $xml) {
            return [];
        }
        $strings = [];
        foreach (self::xmlElement($xml)->si as $item) {
            $strings[] = self::richText($item);
        }

        return $strings;
    }

    /**
     * Styles de cellule dont le format est une date (formats intégrés 14-22,
     * 45-47 ou format personnalisé fait de j/m/a sans être une durée).
     *
     * @return array<int, true>
     */
    private static function dateStyles(\ZipArchive $zip): array
    {
        $xml = self::part($zip, 'xl/styles.xml');
        if (null === $xml) {
            return [];
        }
        $styles = self::xmlElement($xml);
        $custom = [];
        foreach ($styles->numFmts->numFmt ?? [] as $format) {
            $code = strtolower((string) preg_replace('/"[^"]*"|\[[^\]]*\]/', '', (string) $format['formatCode']));
            $custom[(int) $format['numFmtId']] = (bool) preg_match('/[dy]|m{1,4}(?![^;]*[hs])/', $code) && !str_contains($code, '0.0');
        }
        $dates = [];
        $index = 0;
        foreach ($styles->cellXfs->xf ?? [] as $xf) {
            $id = (int) $xf['numFmtId'];
            if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || ($custom[$id] ?? false)) {
                $dates[$index] = true;
            }
            ++$index;
        }

        return $dates;
    }

    private static function firstSheetPath(\ZipArchive $zip): string
    {
        $workbook = self::part($zip, 'xl/workbook.xml');
        $relations = self::part($zip, 'xl/_rels/workbook.xml.rels');
        if (null !== $workbook && null !== $relations) {
            $book = self::xmlElement($workbook);
            $first = $book->sheets->sheet[0] ?? null;
            $relationId = null !== $first ? (string) ($first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'] ?? '') : '';
            foreach (self::xmlElement($relations)->Relationship as $relation) {
                if ((string) $relation['Id'] === $relationId) {
                    $target = ltrim((string) $relation['Target'], '/');

                    return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    private static function part(\ZipArchive $zip, string $name): ?string
    {
        $stat = $zip->statName($name);
        if (false === $stat) {
            return null;
        }
        if ($stat['size'] > self::MAX_PART_BYTES) {
            throw new \InvalidArgumentException('import.file.too_large');
        }
        $content = $zip->getFromName($name);

        return false === $content ? null : $content;
    }

    private static function xmlElement(string $xml): \SimpleXMLElement
    {
        // Pas d'entité externe ni de DTD : un classeur n'en a pas besoin.
        if (preg_match('/<!DOCTYPE/i', $xml)) {
            throw new \InvalidArgumentException('import.file.unreadable');
        }
        $element = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET | LIBXML_COMPACT);
        if (false === $element) {
            throw new \InvalidArgumentException('import.file.unreadable');
        }

        return $element;
    }
}
