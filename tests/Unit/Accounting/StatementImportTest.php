<?php

declare(strict_types=1);

namespace App\Tests\Unit\Accounting;

use App\Modules\Accounting\Application\StatementImport;
use PHPUnit\Framework\TestCase;

/**
 * Lecture des relevés : colonnes reconnues à leurs titres, montant signé ou
 * débit/crédit, empreintes stables (deux opérations identiques restent deux).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class StatementImportTest extends TestCase
{
    public function testMontantSigneEtTitresLongs(): void
    {
        $read = StatementImport::table([
            ['Date de l\'opération', 'Type d\'opération', 'Montant en FCFA', 'ID Transaction', 'Destinataire'],
            ['2026-05-02', 'Transfert reçu', '15 000', 'MP260502.1', 'Awa Koné'],
            ['2026-05-02', 'Paiement marchand', '-2 500', 'MP260502.2', 'Boutique'],
            ['2026-05-02', 'Paiement marchand', '-2 500', '', 'Boutique'],
            ['2026-05-02', 'Paiement marchand', '-2 500', '', 'Boutique'],
        ]);
        self::assertSame([15000.0, -2500.0, -2500.0, -2500.0], array_column($read['lines'], 'amount'));
        self::assertSame('Awa Koné', $read['lines'][0]['partner']);
        self::assertSame('MP260502.1', $read['lines'][0]['reference']);
        $ids = array_column($read['lines'], 'externalId');
        self::assertCount(4, array_unique($ids), 'Deux opérations identiques gardent chacune leur empreinte');
        // Relu à l'identique : mêmes empreintes (pas de doublon à la réimportation).
        self::assertSame($ids, array_column(StatementImport::table([
            ['Date de l\'opération', 'Type d\'opération', 'Montant en FCFA', 'ID Transaction', 'Destinataire'],
            ['2026-05-02', 'Transfert reçu', '15 000', 'MP260502.1', 'Awa Koné'],
            ['2026-05-02', 'Paiement marchand', '-2 500', 'MP260502.2', 'Boutique'],
            ['2026-05-02', 'Paiement marchand', '-2 500', '', 'Boutique'],
            ['2026-05-02', 'Paiement marchand', '-2 500', '', 'Boutique'],
        ])['lines'], 'externalId'));
    }

    public function testDateIllisibleSignaleeEtColonnesInconnuesRefusees(): void
    {
        $read = StatementImport::table([['Date', 'Libellé', 'Débit', 'Crédit'], ['32/13/2026', 'X', '10', ''], ['01/06/2026', 'Y', '', '20']]);
        self::assertCount(1, $read['lines']);
        self::assertSame('import.value.date', $read['errors'][0]['message']);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('accounting.bank.import.columns');
        StatementImport::table([['Nom', 'Ville'], ['Awa', 'Abidjan']]);
    }
}
