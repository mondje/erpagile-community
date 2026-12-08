<?php

declare(strict_types=1);

namespace App\Core\Module\Package;

/**
 * Extraction d'une archive de module sans lui faire confiance pour les chemins.
 *
 * Toutes les entrées sont contrôlées AVANT d'écrire quoi que ce soit :
 * - un seul dossier de premier niveau, au nom de dossier de module (CRM, Sales…) ;
 * - aucun chemin absolu, aucun « .. », aucune barre oblique inverse ni lettre
 *   de lecteur, aucun caractère de contrôle ;
 * - aucun lien symbolique ni fichier spécial ;
 * - limites de nombre d'entrées, de taille par fichier, de taille totale et de
 *   taux de compression (archive « bombe »).
 *
 * Les fichiers sont ensuite écrits un à un, en flux, avec un plafond réel sur
 * les octets lus : la taille annoncée par l'archive n'est pas crue sur parole.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SafeZipExtractor
{
    public const MAX_ENTRIES = 5000;
    public const MAX_FILE_BYTES = 20 * 1024 * 1024;
    public const MAX_TOTAL_BYTES = 100 * 1024 * 1024;
    public const MAX_RATIO = 200;

    private const DIR_PATTERN = '/^[A-Z][A-Za-z0-9]{0,63}$/';
    private const SEGMENT_PATTERN = '/^[A-Za-z0-9_.@+\- ]{1,128}$/';

    /**
     * @return string nom du dossier de premier niveau extrait dans `$destination`
     */
    public function extract(string $zipPath, string $destination): string
    {
        $zip = new \ZipArchive();
        if (true !== $zip->open($zipPath, \ZipArchive::RDONLY)) {
            throw new MarketplaceException('marketplace.package.unreadable');
        }

        try {
            $entries = $this->inspect($zip);
            $top = $entries['top'];

            if (!is_dir($destination) && !mkdir($destination, 0o750, true) && !is_dir($destination)) {
                throw new MarketplaceException('marketplace.package.unreadable', status: 500);
            }

            $written = 0;
            foreach ($entries['items'] as [$index, $name, $isDir]) {
                $target = $destination.'/'.$name;
                if ($isDir) {
                    if (!is_dir($target) && !mkdir($target, 0o750, true) && !is_dir($target)) {
                        throw new MarketplaceException('marketplace.package.unreadable', status: 500);
                    }
                    continue;
                }
                $parent = \dirname($target);
                if (!is_dir($parent) && !mkdir($parent, 0o750, true) && !is_dir($parent)) {
                    throw new MarketplaceException('marketplace.package.unreadable', status: 500);
                }
                $written += $this->copyEntry($zip, $index, $target, self::MAX_TOTAL_BYTES - $written);
            }

            return $top;
        } finally {
            $zip->close();
        }
    }

    /**
     * @return array{top: string, items: list<array{0: int, 1: string, 2: bool}>}
     */
    private function inspect(\ZipArchive $zip): array
    {
        $count = $zip->numFiles;
        if ($count < 1 || $count > self::MAX_ENTRIES) {
            throw new MarketplaceException('marketplace.package.too_many_entries', ['%max%' => self::MAX_ENTRIES]);
        }

        $top = null;
        $total = 0;
        $items = [];
        $seen = [];
        for ($i = 0; $i < $count; ++$i) {
            $stat = $zip->statIndex($i, \ZipArchive::FL_UNCHANGED);
            if (false === $stat) {
                throw new MarketplaceException('marketplace.package.unreadable');
            }
            $name = (string) $stat['name'];
            $isDir = str_ends_with($name, '/');
            $path = $isDir ? substr($name, 0, -1) : $name;

            $segments = explode('/', $path);
            foreach ($segments as $segment) {
                if ('' === $segment || '.' === $segment || '..' === $segment || !preg_match(self::SEGMENT_PATTERN, $segment)) {
                    throw new MarketplaceException('marketplace.package.unsafe_path', ['%path%' => self::printable($name)]);
                }
            }
            if (!preg_match(self::DIR_PATTERN, $segments[0])) {
                throw new MarketplaceException('marketplace.package.unsafe_path', ['%path%' => self::printable($name)]);
            }
            if (null === $top) {
                $top = $segments[0];
            } elseif ($top !== $segments[0]) {
                throw new MarketplaceException('marketplace.package.several_roots');
            }

            // Type de fichier Unix porté par les attributs externes : seuls les
            // fichiers ordinaires et les dossiers sont admis (pas de lien symbolique).
            if ($zip->getExternalAttributesIndex($i, $system, $attributes) && \ZipArchive::OPSYS_UNIX === $system) {
                $type = ($attributes >> 16) & 0o170000;
                if (0 !== $type && 0o100000 !== $type && 0o040000 !== $type) {
                    throw new MarketplaceException('marketplace.package.unsafe_path', ['%path%' => self::printable($name)]);
                }
                if (0o040000 === $type) {
                    $isDir = true;
                }
            }

            $key = strtolower($path);
            if (isset($seen[$key])) {
                throw new MarketplaceException('marketplace.package.unsafe_path', ['%path%' => self::printable($name)]);
            }
            $seen[$key] = true;

            if (!$isDir) {
                $size = (int) $stat['size'];
                $compressed = max(1, (int) $stat['comp_size']);
                if ($size > self::MAX_FILE_BYTES || $size / $compressed > self::MAX_RATIO) {
                    throw new MarketplaceException('marketplace.package.too_large');
                }
                $total += $size;
                if ($total > self::MAX_TOTAL_BYTES) {
                    throw new MarketplaceException('marketplace.package.too_large');
                }
            }

            $items[] = [$i, $path, $isDir];
        }

        return ['top' => (string) $top, 'items' => $items];
    }

    private function copyEntry(\ZipArchive $zip, int $index, string $target, int $budget): int
    {
        $in = $zip->getStream($zip->getNameIndex($index, \ZipArchive::FL_UNCHANGED) ?: '');
        if (false === $in) {
            throw new MarketplaceException('marketplace.package.unreadable');
        }
        $out = fopen($target, 'xb');
        if (false === $out) {
            fclose($in);
            throw new MarketplaceException('marketplace.package.unsafe_path', ['%path%' => self::printable(basename($target))]);
        }

        $bytes = 0;
        try {
            while (!feof($in)) {
                $chunk = fread($in, 65536);
                if (false === $chunk) {
                    throw new MarketplaceException('marketplace.package.unreadable');
                }
                $bytes += strlen($chunk);
                if ($bytes > self::MAX_FILE_BYTES || $bytes > $budget) {
                    throw new MarketplaceException('marketplace.package.too_large');
                }
                fwrite($out, $chunk);
            }
        } finally {
            fclose($in);
            fclose($out);
        }
        chmod($target, 0o640);

        return $bytes;
    }

    private static function printable(string $name): string
    {
        return mb_substr((string) preg_replace('/[^\x20-\x7E]/', '?', $name), 0, 120);
    }
}
