<?php

declare(strict_types=1);

namespace App\Tests\Unit\Document;

use App\Core\Document\QrCode;
use PHPUnit\Framework\TestCase;

/**
 * Générateur de QR code : matrice identique à celle d'une implémentation de
 * référence indépendante (python-qrcode, même version, niveau et masque),
 * choix de la version, montée du niveau de correction, rendu SVG.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class QrCodeTest extends TestCase
{
    /** python-qrcode 8, version 4, correction H, masque 1, sans marge. */
    private const REFERENCE = [
        '111111100101000111100010101111111',
        '100000101001101111100000001000001',
        '101110101100100000111100101011101',
        '101110101010101110101111001011101',
        '101110101110001010011011001011101',
        '100000101111010001000110001000001',
        '111111101010101010101010101111111',
        '000000000101010101010011000000000',
        '001001111011011111100011110111110',
        '011000011111000111110011011101111',
        '111111101010010101001111100111001',
        '011101011101100000000010110101010',
        '100001111011100011110101101011001',
        '101000011110001000110101101100001',
        '000100111000011011010001000010001',
        '000101011111010100001011110011001',
        '111110111101101100101011011101111',
        '000111010101100101010101001100111',
        '111000111010011000100101011001111',
        '010100001100000001000001010111001',
        '101000111101110010001001001100001',
        '011011000011011011110001010000001',
        '110011100110110010100001111111011',
        '000101000010000000101010000001010',
        '111011100001000101001100111110001',
        '000000001010110111001001100010001',
        '111111101110011000000010101010001',
        '100000101111101101110001100011011',
        '101110100100100110011111111111000',
        '101110100101001010100001110110101',
        '101110101000011100001000000010011',
        '100000100100111110011000100000000',
        '111111100010000011101000101010001',
    ];

    public function testMatriceIdentiqueALaReference(): void
    {
        $qr = QrCode::encode('https://erp-agile.com/t/7F3K9QX2AB', QrCode::ECC_HIGH);
        self::assertSame(4, $qr->version);
        self::assertSame(1, $qr->mask, 'Masque choisi par la note de pénalité');
        $rows = array_map(static fn (array $row): string => implode('', array_map(static fn (bool $b): string => $b ? '1' : '0', $row)), $qr->matrix());
        self::assertSame(self::REFERENCE, $rows);
    }

    public function testVersionEtCorrection(): void
    {
        self::assertSame(1, QrCode::encode('TKT-7F3K9Q')->version);
        self::assertSame(21, QrCode::encode('A')->size);
        // 200 octets ne tiennent pas avant la version 8 en correction M.
        $long = QrCode::encode(str_repeat('x', 200));
        self::assertGreaterThanOrEqual(8, $long->version);
        self::assertSame($long->version * 4 + 17, $long->size);
        self::assertSame(40, QrCode::encode(str_repeat('z', 2900), QrCode::ECC_LOW)->version);
        $this->expectException(\LengthException::class);
        QrCode::encode(str_repeat('z', 3000), QrCode::ECC_LOW);
    }

    public function testMotifsDeReperage(): void
    {
        $qr = QrCode::encode('Lagune Market');
        foreach ([[0, 0], [$qr->size - 7, 0], [0, $qr->size - 7]] as [$x, $y]) {
            self::assertTrue($qr->isDark($x, $y));
            self::assertTrue($qr->isDark($x + 6, $y + 6));
            self::assertFalse($qr->isDark($x + 1, $y + 1));
            self::assertTrue($qr->isDark($x + 3, $y + 3), 'Centre du motif');
        }
        self::assertTrue($qr->isDark(8, $qr->size - 8), 'Module sombre obligatoire');
    }

    public function testRenduSvg(): void
    {
        $svg = QrCode::encode('BIL-2026-0001')->toSvg();
        self::assertStringStartsWith('<svg xmlns="http://www.w3.org/2000/svg"', $svg);
        self::assertStringContainsString('viewBox="0 0 29 29"', $svg, '21 modules + 2 × 4 de marge');
        self::assertStringStartsWith('data:image/svg+xml;base64,', QrCode::encode('x')->toDataUri());
    }
}
