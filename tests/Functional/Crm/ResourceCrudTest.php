<?php

declare(strict_types=1);

namespace App\Tests\Functional\Crm;

use App\Tests\Functional\ApiTestCase;

/**
 * Parcours CRUD complet de chaque ressource exposée par le lanceur.
 *
 * Ce test est le filet qui manquait : les défauts corrigés en septembre 2026
 * — société jamais affectée sur les devis, référence circulaire sur les
 * produits, colonnes NOT NULL absentes des formulaires — passaient tous la
 * création et n'échouaient qu'à la relecture ou à la modification.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class ResourceCrudTest extends ApiTestCase
{
    use CrmResourceCases;

    /**
     * Un seul test parcourt toutes les ressources : les dépendances (client,
     * contact, catégorie) sont coûteuses à recréer et un fournisseur PHPUnit
     * s'exécute avant setUp(), donc avant que le client soit authentifié.
     */
    public function testCycleCompletSurChaqueRessource(): void
    {
        $verified = 0;

        foreach ($this->cases() as $label => [$endpoint, $payload, $patch]) {
            $id = $this->createRecord($endpoint, $payload);

            $this->request('GET', sprintf('%s/%s', $endpoint, $id));
            $this->assertStatus(200, sprintf('%s : relecture après création', $label));

            $this->request('PATCH', sprintf('%s/%s', $endpoint, $id), $patch);
            self::assertContains(
                $this->status(),
                [200, 204],
                sprintf('%s : la modification doit aboutir (HTTP %d)', $label, $this->status())
            );

            // La modification doit être persistée, pas seulement acceptée.
            $this->request('GET', sprintf('%s/%s', $endpoint, $id));
            $this->assertStatus(200, sprintf('%s : relecture après modification', $label));
            $body = $this->json();
            self::assertIsArray($body);
            foreach ($patch as $field => $expected) {
                self::assertArrayHasKey($field, $body, sprintf('%s : le champ modifié doit être exposé', $label));
                self::assertEquals(
                    $expected,
                    $body[$field],
                    sprintf('%s : %s doit valoir la nouvelle valeur', $label, $field)
                );
            }

            $this->deleteRecord($endpoint, $id);
            self::assertContains(
                $this->status(),
                [200, 204],
                sprintf('%s : la suppression doit aboutir (HTTP %d)', $label, $this->status())
            );

            $this->request('GET', sprintf('%s/%s', $endpoint, $id));
            self::assertSame(
                404,
                $this->status(),
                sprintf('%s : l\'enregistrement supprimé ne doit plus être lisible', $label)
            );

            ++$verified;
        }

        self::assertSame(13, $verified, 'Les treize ressources écrivables doivent être parcourues.');
    }
}
