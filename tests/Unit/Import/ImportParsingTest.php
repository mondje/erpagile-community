<?php

declare(strict_types=1);

namespace App\Tests\Unit\Import;

use App\Core\Import\SpreadsheetReader;
use App\Core\Import\ValueConverter;
use PHPUnit\Framework\TestCase;

/**
 * Lecture des fichiers (CSV de toutes provenances, classeur Excel) et
 * conversion des cellules selon le type du champ.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ImportParsingTest extends TestCase
{
    public function testCsvExcelFrancaisPointVirguleEtWindows1252(): void
    {
        $content = mb_convert_encoding("Nom;Montant;Ville\r\n\"Société « A »; filiale\";1 234,50;Abidjan\r\nCôte;2;\r\n\r\n", 'Windows-1252', 'UTF-8');
        self::assertSame([['Nom', 'Montant', 'Ville'], ['Société « A »; filiale', '1 234,50', 'Abidjan'], ['Côte', '2', '']], $this->readCsv($content));
    }

    public function testCsvVirguleAvecBomEtGuillemetsDoubles(): void
    {
        $rows = $this->readCsv("\xEF\xBB\xBFname,note\n\"Doe, John\",\"dit \"\"JD\"\"\"\nAna,ok\n");
        self::assertSame(['Doe, John', 'dit "JD"'], $rows[1]);
        self::assertCount(3, $rows);
    }

    public function testClasseurExcelChainesNombresDatesEtCellulesVides(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive();
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Clients" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="worksheet" Target="worksheets/feuille.xml"/></Relationships>');
        $zip->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Nom</t></si><si><t>Né le</t></si><si><r><t>Ko</t></r><r><t>né</t></r></si></sst>');
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts><cellXfs count="2"><xf numFmtId="0"/><xf numFmtId="164"/></cellXfs></styleSheet>');
        $zip->addFromString('xl/worksheets/feuille.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="D1" t="inlineStr"><is><t>Montant</t></is></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>2</v></c><c r="B2" s="1"><v>46388</v></c><c r="D2"><v>0.30000000000000004</v></c></row>'
            .'<row r="3"/>'
            .'<row r="4"><c r="A4" t="str"><v>Calculé</v></c><c r="D4"><v>1500000</v></c></row>'
            .'</sheetData></worksheet>');
        $zip->close();

        try {
            self::assertSame([
                ['Nom', 'Né le', '', 'Montant'],
                ['Koné', '2027-01-01', '', '0.3'],
                ['Calculé', '', '', '1500000'],
            ], SpreadsheetReader::read($path, 'clients.xlsx'));
        } finally {
            unlink($path);
        }
    }

    public function testFichiersRefuses(): void
    {
        foreach ([['x.xls', 'binaire', 'import.file.unsupported'], ['x.csv', "\n\n", 'import.file.empty'], ['x.xlsx', 'pas un zip', 'import.file.unreadable']] as [$name, $content, $key]) {
            $path = tempnam(sys_get_temp_dir(), 'imp');
            file_put_contents($path, $content);
            try {
                SpreadsheetReader::read($path, $name);
                self::fail("{$name} aurait dû être refusé");
            } catch (\InvalidArgumentException $e) {
                self::assertSame($key, $e->getMessage());
            } finally {
                unlink($path);
            }
        }
    }

    public function testNombres(): void
    {
        foreach (['1 234,50' => 1234.5, '1.234,50' => 1234.5, '1,234.50' => 1234.5, '1234.5' => 1234.5, '-12,3' => -12.3, '1 500 000' => 1500000.0, '25 000 F' => 25000.0, '1,234,567' => 1234567.0] as $raw => $expected) {
            self::assertSame([$expected, null], ValueConverter::number((string) $raw), (string) $raw);
        }
        self::assertSame([null, 'import.value.number'], ValueConverter::number('abc'));
    }

    public function testDates(): void
    {
        foreach (['31/12/2026' => '2026-12-31', '2026-12-31' => '2026-12-31', '1/2/26' => '2026-02-01', '31.12.2026' => '2026-12-31', '46022' => '2025-12-31', '2026-03-05 10:30' => '2026-03-05'] as $raw => $expected) {
            self::assertSame([$expected, null], ValueConverter::date((string) $raw), (string) $raw);
        }
        self::assertSame([null, 'import.value.date'], ValueConverter::date('31/02/2026'));
        self::assertSame([null, 'import.value.date'], ValueConverter::date('demain'));
    }

    public function testChoixBooleensEtJours(): void
    {
        $type = ['type' => 'select', 'options' => [['value' => 'company', 'label' => 'Entreprise'], ['value' => 'individual', 'label' => 'Particulier']]];
        self::assertSame(['individual', null], ValueConverter::convert($type, ' PARTICULIER '));
        self::assertSame(['company', null], ValueConverter::convert($type, 'company'));
        self::assertSame([null, 'import.value.option'], ValueConverter::convert($type, 'Coopérative'));
        self::assertSame([true, null], ValueConverter::boolean('Oui'));
        self::assertSame([false, null], ValueConverter::boolean('non'));
        self::assertSame([null, 'import.value.boolean'], ValueConverter::boolean('peut-être'));
        self::assertSame(['6,7', null], ValueConverter::convert(['type' => 'weekdays'], 'samedi, dimanche'));
        self::assertSame([['vip', 'export'], null], ValueConverter::convert(['type' => 'tags'], 'vip; export'));
        self::assertSame(['2026-03', null], ValueConverter::convert(['type' => 'month'], '03/2026'));
        self::assertSame(['08:05', null], ValueConverter::convert(['type' => 'time'], '8h05'));
    }

    /** @return list<list<string>> */
    private function readCsv(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $content);
        try {
            return SpreadsheetReader::read($path, 'fichier.csv');
        } finally {
            unlink($path);
        }
    }
}
