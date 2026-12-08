<?php

declare(strict_types=1);

namespace App\Core\Export;

use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fichier CSV lisible tel quel par Excel et LibreOffice en français :
 * séparateur point-virgule, UTF-8 avec BOM, fins de ligne CRLF, nombres avec
 * un point décimal et sans séparateur de milliers (aucune ambiguïté à l'import
 * dans un logiciel de banque ou de déclaration).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Csv
{
    /**
     * @param list<string>            $headers
     * @param list<list<scalar|null>> $rows
     */
    public static function content(array $headers, array $rows, string $separator = ';'): string
    {
        $out = "\u{FEFF}".self::line($headers, $separator);
        foreach ($rows as $row) {
            $out .= self::line($row, $separator);
        }

        return $out;
    }

    /**
     * @param list<string>            $headers
     * @param list<list<scalar|null>> $rows
     */
    public static function response(string $filename, array $headers, array $rows): Response
    {
        $ascii = preg_replace('/[^A-Za-z0-9._-]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT', $filename) ?: 'export.csv') ?: 'export.csv';

        return new Response(self::content($headers, $rows), Response::HTTP_OK, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => HeaderUtils::makeDisposition(HeaderUtils::DISPOSITION_ATTACHMENT, $filename, $ascii),
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @param list<scalar|null> $cells */
    private static function line(array $cells, string $separator): string
    {
        return implode($separator, array_map(static function ($cell) use ($separator): string {
            if (null === $cell) {
                return '';
            }
            if (is_float($cell)) {
                $cell = rtrim(rtrim(number_format($cell, 2, '.', ''), '0'), '.');
            }
            $cell = (string) $cell;
            // Formule de tableur interdite en tête de cellule (injection CSV).
            if ('' !== $cell && in_array($cell[0], ['=', '+', '-', '@'], true) && !is_numeric($cell)) {
                $cell = "'".$cell;
            }

            return preg_match('/["\r\n'.preg_quote($separator, '/').']/', $cell) ? '"'.str_replace('"', '""', $cell).'"' : $cell;
        }, $cells))."\r\n";
    }
}
