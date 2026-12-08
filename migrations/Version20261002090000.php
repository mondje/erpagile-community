<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

/**
 * Mentions légales de la société, imprimées sur les documents PDF.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Version20261002090000 extends AbstractMigration
{
    private const COLUMNS = [
        'city' => 'VARCHAR(120)',
        'country' => 'VARCHAR(120)',
        'tax_id' => 'VARCHAR(60)',
        'trade_register' => 'VARCHAR(80)',
        'tax_regime' => 'VARCHAR(80)',
        'bank_details' => 'TEXT',
        'document_footer' => 'TEXT',
    ];

    public function getDescription(): string
    {
        return 'companies : ville, pays, NCC, RCCM, régime fiscal, banque, pied de page';
    }

    public function up(Schema $schema): void
    {
        foreach (self::COLUMNS as $column => $type) {
            $this->addSql(sprintf('ALTER TABLE companies ADD %s %s DEFAULT NULL', $column, $type));
        }
    }

    public function down(Schema $schema): void
    {
        foreach (array_keys(self::COLUMNS) as $column) {
            $this->addSql(sprintf('ALTER TABLE companies DROP %s', $column));
        }
    }
}
