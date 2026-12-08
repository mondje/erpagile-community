<?php

declare(strict_types=1);

namespace App\Core\Document;

/**
 * Générateur de QR code (ISO/IEC 18004) en PHP pur, sans extension ni
 * bibliothèque : mode octet (UTF-8), versions 1 à 40, correction d'erreur
 * L, M, Q ou H, choix du masque par la note de pénalité de la norme.
 * Rendu en SVG (imprimé par dompdf, affiché tel quel par le navigateur).
 *
 * Sert aux billets de la billetterie, et à tout document qui porte un code
 * à lire au téléphone (pharmacie, factures…).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class QrCode
{
    public const ECC_LOW = 0;
    public const ECC_MEDIUM = 1;
    public const ECC_QUARTILE = 2;
    public const ECC_HIGH = 3;

    /** Octets de correction par bloc, par niveau (L, M, Q, H) et par version. */
    private const ECC_CODEWORDS_PER_BLOCK = [
        [-1, 7, 10, 15, 20, 26, 18, 20, 24, 30, 18, 20, 24, 26, 30, 22, 24, 28, 30, 28, 28, 28, 28, 30, 30, 26, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        [-1, 10, 16, 26, 18, 24, 16, 18, 22, 22, 26, 30, 22, 22, 24, 24, 28, 28, 26, 26, 26, 26, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28, 28],
        [-1, 13, 22, 18, 26, 18, 24, 18, 22, 20, 24, 28, 26, 24, 20, 30, 24, 28, 28, 26, 30, 28, 30, 30, 30, 30, 28, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
        [-1, 17, 28, 22, 16, 22, 28, 26, 26, 24, 28, 24, 28, 22, 24, 24, 30, 28, 28, 26, 28, 30, 24, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30, 30],
    ];

    /** Nombre de blocs de correction, par niveau et par version. */
    private const NUM_ERROR_CORRECTION_BLOCKS = [
        [-1, 1, 1, 1, 1, 1, 2, 2, 2, 2, 4, 4, 4, 4, 4, 6, 6, 6, 6, 7, 8, 8, 9, 9, 10, 12, 12, 12, 13, 14, 15, 16, 17, 18, 19, 19, 20, 21, 22, 24, 25],
        [-1, 1, 1, 1, 2, 2, 4, 4, 4, 5, 5, 5, 8, 9, 9, 10, 10, 11, 13, 14, 16, 17, 17, 18, 20, 21, 23, 25, 26, 28, 29, 31, 33, 35, 37, 38, 40, 43, 45, 47, 49],
        [-1, 1, 1, 2, 2, 4, 4, 6, 6, 8, 8, 8, 10, 12, 16, 12, 17, 16, 18, 21, 20, 23, 23, 25, 27, 29, 34, 34, 35, 38, 40, 43, 45, 48, 51, 53, 56, 59, 62, 65, 68],
        [-1, 1, 1, 2, 4, 4, 4, 5, 6, 8, 8, 11, 11, 16, 16, 18, 16, 19, 21, 25, 25, 25, 34, 30, 32, 35, 37, 40, 42, 45, 48, 51, 54, 57, 60, 63, 66, 70, 74, 77, 81],
    ];

    /** Bits de format du niveau de correction (L=01, M=00, Q=11, H=10). */
    private const FORMAT_BITS = [1, 0, 3, 2];

    public readonly int $version;
    public readonly int $size;
    public readonly int $mask;

    /** @var list<list<bool>> modules[y][x], vrai = sombre */
    private array $modules = [];

    /** @var list<list<bool>> */
    private array $isFunction = [];

    private function __construct(int $version, private readonly int $ecc, array $dataCodewords, int $mask)
    {
        $this->version = $version;
        $this->size = $version * 4 + 17;
        $row = array_fill(0, $this->size, false);
        $this->modules = array_fill(0, $this->size, $row);
        $this->isFunction = array_fill(0, $this->size, $row);

        $this->drawFunctionPatterns();
        $this->drawCodewords($this->addEccAndInterleave($dataCodewords));

        if ($mask < 0) {
            $best = PHP_INT_MAX;
            for ($candidate = 0; $candidate < 8; ++$candidate) {
                $this->applyMask($candidate);
                $this->drawFormatBits($candidate);
                $penalty = $this->penaltyScore();
                if ($penalty < $best) {
                    $mask = $candidate;
                    $best = $penalty;
                }
                $this->applyMask($candidate); // XOR : défait le masque
            }
        }
        $this->mask = $mask;
        $this->applyMask($mask);
        $this->drawFormatBits($mask);
    }

    /**
     * Encode un texte (octets UTF-8) dans la plus petite version qui le contient.
     * Le niveau de correction monte de lui-même s'il reste de la place.
     */
    public static function encode(string $text, int $ecc = self::ECC_MEDIUM, int $minVersion = 1, int $mask = -1): self
    {
        if ($ecc < 0 || $ecc > 3) {
            throw new \InvalidArgumentException('Niveau de correction inconnu.');
        }
        $bytes = array_values(unpack('C*', $text) ?: []);
        $length = count($bytes);

        $version = max(1, $minVersion);
        for (;; ++$version) {
            if ($version > 40) {
                throw new \LengthException('Texte trop long pour un QR code.');
            }
            $capacity = self::numDataCodewords($version, $ecc) * 8;
            $used = 4 + self::countBits($version) + $length * 8;
            if ($used <= $capacity) {
                break;
            }
        }
        // Meilleure correction possible à cette version.
        for ($better = self::ECC_HIGH; $better > $ecc; --$better) {
            if (4 + self::countBits($version) + $length * 8 <= self::numDataCodewords($version, $better) * 8) {
                $ecc = $better;
                break;
            }
        }

        $bits = [];
        self::appendBits($bits, 0b0100, 4); // mode octet
        self::appendBits($bits, $length, self::countBits($version));
        foreach ($bytes as $byte) {
            self::appendBits($bits, $byte, 8);
        }
        $capacity = self::numDataCodewords($version, $ecc) * 8;
        self::appendBits($bits, 0, min(4, $capacity - count($bits)));
        self::appendBits($bits, 0, (8 - count($bits) % 8) % 8);
        for ($pad = 0xEC; count($bits) < $capacity; $pad ^= 0xEC ^ 0x11) {
            self::appendBits($bits, $pad, 8);
        }

        $codewords = array_fill(0, intdiv(count($bits), 8), 0);
        foreach ($bits as $i => $bit) {
            $codewords[$i >> 3] |= $bit << (7 - ($i & 7));
        }

        return new self($version, $ecc, $codewords, $mask);
    }

    public function isDark(int $x, int $y): bool
    {
        return $x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size && $this->modules[$y][$x];
    }

    /** @return list<list<bool>> */
    public function matrix(): array
    {
        return $this->modules;
    }

    /**
     * Image SVG : un seul tracé pour les modules sombres, marge blanche de
     * `border` modules (4 selon la norme), taille en unités de module.
     */
    public function toSvg(int $border = 4, string $dark = '#000000', string $light = '#FFFFFF'): string
    {
        $total = $this->size + 2 * $border;
        $path = '';
        for ($y = 0; $y < $this->size; ++$y) {
            for ($x = 0; $x < $this->size; ++$x) {
                if ($this->modules[$y][$x]) {
                    $path .= sprintf('M%d,%dh1v1h-1z', $x + $border, $y + $border);
                }
            }
        }

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" version="1.1" viewBox="0 0 %1$d %1$d" width="%1$d" height="%1$d" shape-rendering="crispEdges">'
            .'<rect width="100%%" height="100%%" fill="%2$s"/><path d="%3$s" fill="%4$s"/></svg>',
            $total, $light, $path, $dark,
        );
    }

    /** Image en data URI, pour un `<img>` d'un PDF ou d'une page. */
    public function toDataUri(int $border = 4): string
    {
        return 'data:image/svg+xml;base64,'.base64_encode($this->toSvg($border));
    }

    // ── Construction ────────────────────────────────────────────────────────

    private static function countBits(int $version): int
    {
        return $version <= 9 ? 8 : 16;
    }

    /** @param list<int> $bits */
    private static function appendBits(array &$bits, int $value, int $length): void
    {
        for ($i = $length - 1; $i >= 0; --$i) {
            $bits[] = ($value >> $i) & 1;
        }
    }

    private static function numRawDataModules(int $version): int
    {
        $result = (16 * $version + 128) * $version + 64;
        if ($version >= 2) {
            $align = intdiv($version, 7) + 2;
            $result -= (25 * $align - 10) * $align - 55;
            if ($version >= 7) {
                $result -= 36;
            }
        }

        return $result;
    }

    private static function numDataCodewords(int $version, int $ecc): int
    {
        return intdiv(self::numRawDataModules($version), 8)
            - self::ECC_CODEWORDS_PER_BLOCK[$ecc][$version] * self::NUM_ERROR_CORRECTION_BLOCKS[$ecc][$version];
    }

    private function setFunction(int $x, int $y, bool $dark): void
    {
        $this->modules[$y][$x] = $dark;
        $this->isFunction[$y][$x] = true;
    }

    private function drawFunctionPatterns(): void
    {
        for ($i = 0; $i < $this->size; ++$i) {
            $this->setFunction(6, $i, 0 === $i % 2);
            $this->setFunction($i, 6, 0 === $i % 2);
        }
        $this->drawFinder(3, 3);
        $this->drawFinder($this->size - 4, 3);
        $this->drawFinder(3, $this->size - 4);

        $positions = $this->alignmentPositions();
        $count = count($positions);
        foreach ($positions as $i => $px) {
            foreach ($positions as $j => $py) {
                // Pas d'alignement sur les trois motifs de repérage.
                if ((0 === $i && 0 === $j) || (0 === $i && $j === $count - 1) || ($i === $count - 1 && 0 === $j)) {
                    continue;
                }
                $this->drawAlignment($px, $py);
            }
        }
        $this->drawFormatBits(0);
        $this->drawVersion();
    }

    private function drawFinder(int $cx, int $cy): void
    {
        for ($dy = -4; $dy <= 4; ++$dy) {
            for ($dx = -4; $dx <= 4; ++$dx) {
                $distance = max(abs($dx), abs($dy));
                $x = $cx + $dx;
                $y = $cy + $dy;
                if ($x >= 0 && $x < $this->size && $y >= 0 && $y < $this->size) {
                    $this->setFunction($x, $y, 2 !== $distance && 4 !== $distance);
                }
            }
        }
    }

    private function drawAlignment(int $cx, int $cy): void
    {
        for ($dy = -2; $dy <= 2; ++$dy) {
            for ($dx = -2; $dx <= 2; ++$dx) {
                $this->setFunction($cx + $dx, $cy + $dy, 1 !== max(abs($dx), abs($dy)));
            }
        }
    }

    /** @return list<int> */
    private function alignmentPositions(): array
    {
        if (1 === $this->version) {
            return [];
        }
        $count = intdiv($this->version, 7) + 2;
        $step = 32 === $this->version ? 26 : (int) ceil(($this->version * 4 + 4) / ($count * 2 - 2)) * 2;
        $result = [6];
        for ($position = $this->size - 7; count($result) < $count; $position -= $step) {
            array_splice($result, 1, 0, [$position]);
        }

        return $result;
    }

    private function drawFormatBits(int $mask): void
    {
        $data = self::FORMAT_BITS[$this->ecc] << 3 | $mask;
        $remainder = $data;
        for ($i = 0; $i < 10; ++$i) {
            $remainder = ($remainder << 1) ^ (($remainder >> 9) * 0x537);
        }
        $bits = ($data << 10 | $remainder) ^ 0x5412;
        $bit = static fn (int $i): bool => 1 === (($bits >> $i) & 1);

        for ($i = 0; $i <= 5; ++$i) {
            $this->setFunction(8, $i, $bit($i));
        }
        $this->setFunction(8, 7, $bit(6));
        $this->setFunction(8, 8, $bit(7));
        $this->setFunction(7, 8, $bit(8));
        for ($i = 9; $i < 15; ++$i) {
            $this->setFunction(14 - $i, 8, $bit($i));
        }
        for ($i = 0; $i < 8; ++$i) {
            $this->setFunction($this->size - 1 - $i, 8, $bit($i));
        }
        for ($i = 8; $i < 15; ++$i) {
            $this->setFunction(8, $this->size - 15 + $i, $bit($i));
        }
        $this->setFunction(8, $this->size - 8, true);
    }

    private function drawVersion(): void
    {
        if ($this->version < 7) {
            return;
        }
        $remainder = $this->version;
        for ($i = 0; $i < 12; ++$i) {
            $remainder = ($remainder << 1) ^ (($remainder >> 11) * 0x1F25);
        }
        $bits = $this->version << 12 | $remainder;
        for ($i = 0; $i < 18; ++$i) {
            $dark = 1 === (($bits >> $i) & 1);
            $a = $this->size - 11 + $i % 3;
            $b = intdiv($i, 3);
            $this->setFunction($a, $b, $dark);
            $this->setFunction($b, $a, $dark);
        }
    }

    /**
     * @param list<int> $data
     *
     * @return list<int>
     */
    private function addEccAndInterleave(array $data): array
    {
        $blocks = self::NUM_ERROR_CORRECTION_BLOCKS[$this->ecc][$this->version];
        $eccLength = self::ECC_CODEWORDS_PER_BLOCK[$this->ecc][$this->version];
        $raw = intdiv(self::numRawDataModules($this->version), 8);
        $short = $blocks - $raw % $blocks;
        $shortLength = intdiv($raw, $blocks);

        $divisor = self::reedSolomonDivisor($eccLength);
        $all = [];
        for ($i = 0, $k = 0; $i < $blocks; ++$i) {
            $length = $shortLength - $eccLength + ($i < $short ? 0 : 1);
            $block = array_slice($data, $k, $length);
            $k += $length;
            $ecc = self::reedSolomonRemainder($block, $divisor);
            if ($i < $short) {
                $block[] = 0;
            }
            $all[] = array_merge($block, $ecc);
        }

        $result = [];
        $width = count($all[0]);
        for ($i = 0; $i < $width; ++$i) {
            foreach ($all as $j => $block) {
                if ($i !== $shortLength - $eccLength || $j >= $short) {
                    $result[] = $block[$i];
                }
            }
        }

        return $result;
    }

    /** @return list<int> */
    private static function reedSolomonDivisor(int $degree): array
    {
        $result = array_fill(0, $degree, 0);
        $result[$degree - 1] = 1;
        $root = 1;
        for ($i = 0; $i < $degree; ++$i) {
            for ($j = 0; $j < $degree; ++$j) {
                $result[$j] = self::multiply($result[$j], $root);
                if ($j + 1 < $degree) {
                    $result[$j] ^= $result[$j + 1];
                }
            }
            $root = self::multiply($root, 0x02);
        }

        return $result;
    }

    /**
     * @param list<int> $data
     * @param list<int> $divisor
     *
     * @return list<int>
     */
    private static function reedSolomonRemainder(array $data, array $divisor): array
    {
        $result = array_fill(0, count($divisor), 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($result);
            $result[] = 0;
            foreach ($divisor as $i => $coefficient) {
                $result[$i] ^= self::multiply($coefficient, $factor);
            }
        }

        return $result;
    }

    /** Produit dans GF(2^8) modulo x^8 + x^4 + x^3 + x^2 + 1. */
    private static function multiply(int $x, int $y): int
    {
        $z = 0;
        for ($i = 7; $i >= 0; --$i) {
            $z = ($z << 1) ^ (($z >> 7) * 0x11D);
            $z ^= (($y >> $i) & 1) * $x;
        }

        return $z & 0xFF;
    }

    /** @param list<int> $data */
    private function drawCodewords(array $data): void
    {
        $i = 0;
        $total = count($data) * 8;
        for ($right = $this->size - 1; $right >= 1; $right -= 2) {
            if (6 === $right) {
                $right = 5;
            }
            for ($vertical = 0; $vertical < $this->size; ++$vertical) {
                for ($j = 0; $j < 2; ++$j) {
                    $x = $right - $j;
                    $upward = 0 === (($right + 1) & 2);
                    $y = $upward ? $this->size - 1 - $vertical : $vertical;
                    if (!$this->isFunction[$y][$x] && $i < $total) {
                        $this->modules[$y][$x] = 1 === (($data[$i >> 3] >> (7 - ($i & 7))) & 1);
                        ++$i;
                    }
                }
            }
        }
    }

    private function applyMask(int $mask): void
    {
        for ($y = 0; $y < $this->size; ++$y) {
            for ($x = 0; $x < $this->size; ++$x) {
                $invert = match ($mask) {
                    0 => 0 === ($x + $y) % 2,
                    1 => 0 === $y % 2,
                    2 => 0 === $x % 3,
                    3 => 0 === ($x + $y) % 3,
                    4 => 0 === (intdiv($x, 3) + intdiv($y, 2)) % 2,
                    5 => 0 === $x * $y % 2 + $x * $y % 3,
                    6 => 0 === ($x * $y % 2 + $x * $y % 3) % 2,
                    default => 0 === (($x + $y) % 2 + $x * $y % 3) % 2,
                };
                if ($invert && !$this->isFunction[$y][$x]) {
                    $this->modules[$y][$x] = !$this->modules[$y][$x];
                }
            }
        }
    }

    /** Note de pénalité de la norme : séries, blocs 2×2, faux motifs de repérage, équilibre. */
    private function penaltyScore(): int
    {
        $size = $this->size;
        $penalty = 0;
        $lines = [];
        for ($y = 0; $y < $size; ++$y) {
            $lines[] = $this->modules[$y];
            $lines[] = array_column($this->modules, $y);
        }
        foreach ($lines as $line) {
            $run = 1;
            for ($i = 1; $i < $size; ++$i) {
                if ($line[$i] === $line[$i - 1]) {
                    ++$run;
                    if (5 === $run) {
                        $penalty += 3;
                    } elseif ($run > 5) {
                        ++$penalty;
                    }
                } else {
                    $run = 1;
                }
            }
            // Motif 1:1:3:1:1 bordé de 4 modules clairs.
            $padded = array_merge(array_fill(0, 4, false), $line, array_fill(0, 4, false));
            $count = count($padded);
            for ($i = 0; $i + 11 <= $count; ++$i) {
                $window = array_slice($padded, $i, 11);
                if ($window === [true, false, true, true, true, false, true, false, false, false, false]
                    || $window === [false, false, false, false, true, false, true, true, true, false, true]) {
                    $penalty += 40;
                }
            }
        }
        $dark = 0;
        for ($y = 0; $y < $size; ++$y) {
            for ($x = 0; $x < $size; ++$x) {
                $dark += $this->modules[$y][$x] ? 1 : 0;
                if ($x < $size - 1 && $y < $size - 1) {
                    $color = $this->modules[$y][$x];
                    if ($color === $this->modules[$y][$x + 1] && $color === $this->modules[$y + 1][$x] && $color === $this->modules[$y + 1][$x + 1]) {
                        $penalty += 3;
                    }
                }
            }
        }
        $total = $size * $size;
        $penalty += max(0, (int) ceil(abs($dark * 20 - $total * 10) / $total) - 1) * 10;

        return $penalty;
    }
}
