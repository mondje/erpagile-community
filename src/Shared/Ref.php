<?php

declare(strict_types=1);

namespace App\Shared;

/**
 * Référence courte vers une entité liée, pour la sérialisation.
 *
 * Exposer une relation Doctrine telle quelle dans un groupe de sérialisation
 * entraîne toute l'entité liée, puis ses propres relations : une auto-référence
 * (un employé et son manager) boucle, et une liste de cent lignes embarque cent
 * graphes complets. Une référence { id, libellé } suffit à une colonne de liste
 * (`department.name`) comme au champ relation d'un formulaire, qui en tire l'id.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class Ref
{
    /**
     * @param array<string, string> $fields clé de sortie => getter (sans le préfixe get)
     *
     * @return array<string, mixed>|null
     */
    public static function of(?object $entity, array $fields = ['name' => 'name']): ?array
    {
        if (null === $entity) {
            return null;
        }

        $ref = ['id' => method_exists($entity, 'getId') ? $entity->getId() : null];

        foreach ($fields as $key => $property) {
            $getter = 'get'.ucfirst($property);
            $ref[$key] = method_exists($entity, $getter) ? $entity->{$getter}() : null;
        }

        return $ref;
    }
}
