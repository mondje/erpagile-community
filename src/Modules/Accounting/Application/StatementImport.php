<?php

declare(strict_types=1);

namespace App\Modules\Accounting\Application;

use App\Core\Import\SpreadsheetReader;
use App\Core\Import\ValueConverter;

/**
 * Lecture d'un relevé téléchargé depuis la banque ou l'opérateur de monnaie
 * électronique : OFX/QFX (format bancaire standard), CSV ou Excel. Les
 * colonnes d'un tableur sont reconnues à leurs titres (date d'opération,
 * libellé, débit, crédit ou montant signé, référence).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class StatementImport
{
    /** Titres de colonnes reconnus (comparés sans casse ni accents), par ordre de préférence. */
    private const HEADERS = [
        'date' => ['date operation', 'date d operation', 'date de l operation', 'date comptable', 'booking date', 'transaction date', 'date', 'date valeur', 'date de valeur', 'value date', 'jour'],
        'label' => ['libelle', 'libelle operation', 'description', 'designation', 'motif', 'details', 'detail', 'narration', 'label', 'operation', 'type d operation', 'nature'],
        'reference' => ['reference', 'ref', 'n de piece', 'piece', 'numero', 'n operation', 'id transaction', 'transaction id', 'cheque', 'n cheque'],
        'partner' => ['tiers', 'beneficiaire', 'emetteur', 'contrepartie', 'counterparty', 'payee', 'expediteur', 'destinataire', 'nom'],
        'debit' => ['debit', 'debits', 'montant debit', 'retrait', 'retraits', 'sortie', 'sorties', 'withdrawal', 'withdrawals', 'paid out'],
        'credit' => ['credit', 'credits', 'montant credit', 'depot', 'depots', 'versement', 'entree', 'entrees', 'deposit', 'deposits', 'paid in'],
        'amount' => ['montant', 'amount', 'somme', 'valeur', 'montant net'],
    ];

    /**
     * @return array{lines: list<array{date: string, label: string, reference: ?string, partner: ?string, amount: float, externalId: string}>, errors: list<array{row: int, message: string}>, closingBalance: ?float}
     *
     * @throws \InvalidArgumentException clé de traduction si le fichier est illisible ou ses colonnes inconnues
     */
    public static function read(string $path, string $name): array
    {
        $head = (string) file_get_contents($path, false, null, 0, 4096);
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (in_array($extension, ['ofx', 'qfx'], true) || str_contains(strtoupper($head), '<OFX>')) {
            if (filesize($path) > SpreadsheetReader::MAX_BYTES) {
                throw new \InvalidArgumentException('import.file.too_large');
            }

            return self::ofx((string) file_get_contents($path));
        }

        return self::table(SpreadsheetReader::read($path, $name));
    }

    /**
     * @param list<list<string>> $rows
     *
     * @return array{lines: list<array<string, mixed>>, errors: list<array{row: int, message: string}>, closingBalance: ?float}
     */
    public static function table(array $rows): array
    {
        // L'en-tête peut suivre quelques lignes d'information (nom de la banque, période…).
        $columns = null;
        $headerIndex = 0;
        foreach (array_slice($rows, 0, 15, true) as $index => $row) {
            $found = self::columns($row);
            if (isset($found['date']) && (isset($found['amount']) || isset($found['debit']) || isset($found['credit']))) {
                [$columns, $headerIndex] = [$found, $index];
                break;
            }
        }
        if (null === $columns) {
            throw new \InvalidArgumentException('accounting.bank.import.columns');
        }

        $lines = [];
        $errors = [];
        $seen = [];
        foreach (array_slice($rows, $headerIndex + 1, null, true) as $index => $row) {
            $cell = static fn (string $key): string => isset($columns[$key]) ? trim($row[$columns[$key]] ?? '') : '';
            $rawDate = $cell('date');
            $label = $cell('label');
            // Lignes de total ou de solde sans date : ignorées.
            if ('' === $rawDate) {
                continue;
            }
            [$date, $dateError] = ValueConverter::date($rawDate);
            if (null !== $dateError) {
                $errors[] = ['row' => $index + 1, 'message' => 'import.value.date', 'value' => $rawDate];
                continue;
            }
            $amount = null;
            if (isset($columns['amount']) && '' !== $cell('amount')) {
                [$amount] = ValueConverter::number($cell('amount'));
            } else {
                $debit = '' !== $cell('debit') ? ValueConverter::number($cell('debit'))[0] : null;
                $credit = '' !== $cell('credit') ? ValueConverter::number($cell('credit'))[0] : null;
                if (null !== $debit || null !== $credit) {
                    $amount = abs((float) $credit) - abs((float) $debit);
                }
            }
            if (null === $amount || abs($amount) < 0.005) {
                if ('' !== $label) {
                    $errors[] = ['row' => $index + 1, 'message' => 'import.value.number', 'value' => $cell('amount') ?: $cell('debit').$cell('credit')];
                }
                continue;
            }
            $lines[] = self::line((string) $date, $label ?: $cell('reference'), $cell('reference') ?: null, $cell('partner') ?: null, $amount, null, $seen);
        }

        return ['lines' => $lines, 'errors' => $errors, 'closingBalance' => null];
    }

    /** @return array{lines: list<array<string, mixed>>, errors: list<array{row: int, message: string}>, closingBalance: ?float} */
    public static function ofx(string $content): array
    {
        if (!mb_check_encoding($content, 'UTF-8')) {
            $content = (string) mb_convert_encoding($content, 'UTF-8', 'Windows-1252');
        }
        $lines = [];
        $seen = [];
        preg_match_all('/<STMTTRN>(.*?)(?:<\/STMTTRN>|(?=<STMTTRN>)|(?=<\/BANKTRANLIST>))/is', $content, $blocks);
        foreach ($blocks[1] as $block) {
            $tag = static function (string $name) use ($block): ?string {
                return preg_match('/<'.$name.'>\s*([^<\r\n]*)/i', $block, $m) ? html_entity_decode(trim($m[1]), ENT_QUOTES | ENT_XML1, 'UTF-8') : null;
            };
            $date = $tag('DTPOSTED') ?? $tag('DTUSER');
            $amount = $tag('TRNAMT');
            if (null === $date || null === $amount || !preg_match('/^(\d{4})(\d{2})(\d{2})/', $date, $d)) {
                continue;
            }
            [$value] = ValueConverter::number($amount);
            if (null === $value || abs($value) < 0.005) {
                continue;
            }
            $name = (string) ($tag('NAME') ?? '');
            $memo = (string) ($tag('MEMO') ?? '');
            $label = trim($name.('' !== $memo && $memo !== $name ? ' — '.$memo : '')) ?: (string) $tag('TRNTYPE');
            $lines[] = self::line(sprintf('%s-%s-%s', $d[1], $d[2], $d[3]), $label, $tag('CHECKNUM') ?? $tag('REFNUM'), $name ?: null, $value, $tag('FITID'), $seen);
        }
        $closing = null;
        if (preg_match('/<LEDGERBAL>.*?<BALAMT>\s*([^<\r\n]+)/is', $content, $m)) {
            $closing = ValueConverter::number($m[1])[0];
        }
        if ([] === $lines) {
            throw new \InvalidArgumentException('accounting.bank.import.empty');
        }

        return ['lines' => $lines, 'errors' => [], 'closingBalance' => $closing];
    }

    /** @return array<string, int> champ => colonne */
    private static function columns(array $row): array
    {
        $normalized = array_map(static fn (string $c) => trim((string) preg_replace('/[^a-z0-9]+/', ' ', ValueConverter::normalize($c))), $row);
        $found = [];
        foreach (self::HEADERS as $field => $names) {
            foreach ($names as $name) {
                foreach ($normalized as $column => $header) {
                    if ($header === $name && !in_array($column, $found, true)) {
                        $found[$field] = $column;
                        continue 3;
                    }
                }
            }
        }
        // Titres plus longs (« Montant en FCFA », « Date de l'opération ») : début du titre.
        foreach (self::HEADERS as $field => $names) {
            if (isset($found[$field])) {
                continue;
            }
            foreach ($normalized as $column => $header) {
                if (in_array($column, $found, true) || '' === $header) {
                    continue;
                }
                foreach ($names as $name) {
                    if (str_starts_with($header, $name.' ')) {
                        $found[$field] = $column;
                        continue 3;
                    }
                }
            }
        }

        return $found;
    }

    /**
     * @param array<string, int> $seen empreintes déjà vues dans ce fichier (deux opérations identiques le même jour restent deux)
     *
     * @return array{date: string, label: string, reference: ?string, partner: ?string, amount: float, externalId: string}
     */
    private static function line(string $date, string $label, ?string $reference, ?string $partner, float $amount, ?string $fitId, array &$seen): array
    {
        $amount = round($amount, 2);
        if (null !== $fitId && '' !== $fitId) {
            $external = 'fit:'.mb_substr($fitId, 0, 90);
        } else {
            $fingerprint = sha1($date.'|'.number_format($amount, 2, '.', '').'|'.ValueConverter::normalize($label).'|'.ValueConverter::normalize((string) $reference));
            $seen[$fingerprint] = ($seen[$fingerprint] ?? 0) + 1;
            $external = 'h:'.substr($fingerprint, 0, 40).'#'.$seen[$fingerprint];
        }

        return [
            'date' => $date,
            'label' => mb_substr('' !== trim($label) ? trim($label) : '—', 0, 255),
            'reference' => null === $reference || '' === trim($reference) ? null : mb_substr(trim($reference), 0, 100),
            'partner' => null === $partner || '' === trim($partner) ? null : mb_substr(trim($partner), 0, 150),
            'amount' => $amount,
            'externalId' => $external,
        ];
    }
}
