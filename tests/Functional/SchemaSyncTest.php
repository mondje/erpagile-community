<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Tools\SchemaTool;
use Doctrine\ORM\Tools\SchemaValidator;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Le schéma de la base et le mapping des entités doivent rester d'accord.
 *
 * `doctrine:schema:validate` signalait un écart de 533 instructions, et cet
 * écart cachait des défauts réels : les montants étaient déclarés en FLOAT alors
 * que la base les stockait en NUMERIC (une synchronisation aveugle les aurait
 * convertis en virgule flottante binaire), quatre index uniques composites avec
 * company_id existaient sans être déclarés (le schéma voulait les remplacer par
 * des uniques globaux, ce qui aurait interdit à deux sociétés d'émettre le même
 * numéro de devis), et crm_status_histories portait une colonne NOT NULL non
 * mappée qui faisait échouer toute insertion d'historique.
 *
 * Tant que l'écart était permanent, aucune de ces anomalies ne se distinguait du
 * bruit. Ce test rend l'écart significatif de nouveau.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SchemaSyncTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);
    }

    /**
     * Le mapping doit être cohérent avec lui-même.
     *
     * C'est ce contrôle qui attrape un type PHP en désaccord avec le type DBAL —
     * une propriété `float` sur une colonne `decimal`, par exemple, où Doctrine
     * rend une chaîne.
     */
    public function testLeMappingDesEntitesEstValide(): void
    {
        $errors = (new SchemaValidator($this->em))->validateMapping();

        $messages = [];

        foreach ($errors as $class => $classErrors) {
            foreach ($classErrors as $error) {
                $messages[] = sprintf('%s : %s', $class, $error);
            }
        }

        self::assertSame([], $messages, "Mapping invalide :\n  - ".implode("\n  - ", $messages));
    }

    /**
     * La base doit correspondre au mapping, sans aucune instruction d'ajustement.
     *
     * La base de test est construite depuis le mapping (voir bin/prepare-test-db),
     * ce qui rendrait ce contrôle vrai par construction. Sa valeur est ailleurs :
     * il échoue dès qu'une entité déclare quelque chose que la couche de
     * persistance ne sait pas produire — un index sur une colonne absente, une
     * contrainte que la plateforme refuse.
     *
     * L'accord entre les *migrations* et le mapping se vérifie autrement, en
     * construisant une base par `doctrine:migrations:migrate` puis
     * `erpagile:module:install`, et en comparant : c'est ce que fait
     * bin/check-migrations-match-mapping.
     */
    public function testLeSchemaDeLaBaseCorrespondAuMapping(): void
    {
        $metadata = $this->em->getMetadataFactory()->getAllMetadata();
        self::assertNotEmpty($metadata, 'Aucune métadonnée : le test serait vrai par vacuité.');

        $statements = (new SchemaTool($this->em))->getUpdateSchemaSql($metadata);

        self::assertSame([], $statements, sprintf(
            "%d instruction(s) seraient nécessaires pour rejoindre le mapping :\n  %s",
            count($statements),
            implode("\n  ", array_slice($statements, 0, 25))
        ));
    }
}
