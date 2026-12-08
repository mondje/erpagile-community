<?php

declare(strict_types=1);

namespace App\Tests\Unit\Module;

use App\Core\License\LicenseRegistry;
use PHPUnit\Framework\TestCase;

/**
 * Every module states its licence, which must match its edition, and ships
 * the full text of that licence: a module downloaded alone from the
 * Marketplace carries its own terms (NOTICE, section 1).
 */
final class ModuleLicenseTest extends TestCase
{
    private const ROOT = __DIR__.'/../../..';

    /** @return iterable<string, array{string}> */
    public static function modules(): iterable
    {
        foreach (glob(self::ROOT.'/src/Modules/*/module.php') ?: [] as $manifest) {
            yield basename(dirname($manifest)) => [dirname($manifest)];
        }
    }

    /**
     * @dataProvider modules
     */
    public function testLicenceDeclareeEtLivree(string $dir): void
    {
        $manifest = include $dir.'/module.php';
        $type = $manifest['pricing']['type'] ?? LicenseRegistry::FREE;
        $edition = in_array($type, [LicenseRegistry::FREEMIUM, LicenseRegistry::SUBSCRIPTION], true) ? $type : LicenseRegistry::FREE;

        self::assertSame(LicenseRegistry::LICENSES[$edition], $manifest['license'] ?? null, 'license key of '.basename($dir));

        $expected = match ($edition) {
            LicenseRegistry::FREEMIUM => self::ROOT.'/licenses/FREEMIUM.txt',
            LicenseRegistry::SUBSCRIPTION => self::ROOT.'/licenses/COMMERCIAL.txt',
            default => self::ROOT.'/LICENSE',
        };
        self::assertFileExists($dir.'/LICENSE.txt');
        self::assertFileEquals($expected, $dir.'/LICENSE.txt', 'LICENSE.txt of '.basename($dir));
    }

    public function testTextesDuSocle(): void
    {
        self::assertStringContainsString('GNU LESSER GENERAL PUBLIC LICENSE', (string) file_get_contents(self::ROOT.'/LICENSE'));
        self::assertStringContainsString('GNU GENERAL PUBLIC LICENSE', (string) file_get_contents(self::ROOT.'/COPYING'));
        self::assertStringContainsString('Propulsé par ERP Agile', (string) file_get_contents(self::ROOT.'/NOTICE'));
    }
}
