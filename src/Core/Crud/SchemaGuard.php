<?php

declare(strict_types=1);

namespace App\Core\Crud;

use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Mapping\ToOneOwningSideMapping;

/**
 * Contrôles déduits du schéma de la base, avant l'écriture : texte plus long
 * que sa colonne, champ obligatoire resté vide, relation obligatoire absente.
 *
 * Sans eux, ces erreurs n'apparaissaient qu'au flush, en erreur 500 portant le
 * message SQL brut (« value too long for type character varying(20) », « null
 * value in column customer_id ») : l'utilisateur ne savait pas quel champ
 * corriger. Ici chaque problème est rattaché à son champ, avec un message
 * traduisible (domaine validators).
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class SchemaGuard
{
    /** Champs remplis par le système (identifiant, horodatage, auteur, société). */
    private const SYSTEM_FIELDS = ['id', 'createdAt', 'updatedAt', 'createdBy', 'updatedBy', 'company'];

    /** Champs qu'un écouteur remplit à l'enregistrement (voir CompanyProvisioner). */
    private const SET_ON_PERSIST = [\App\Entity\Company::class => ['countryCode', 'currency']];

    /**
     * @return array<string, list<array{0: string, 1: array<string, int|string>}>> champ => [[clé de message, paramètres]]
     */
    public static function violations(EntityManagerInterface $em, object $entity): array
    {
        $class = $entity::class;
        if ($em->getMetadataFactory()->isTransient($class)) {
            return [];
        }
        /** @var ClassMetadata<object> $meta */
        $meta = $em->getClassMetadata($class);
        $violations = [];

        foreach ($meta->getFieldNames() as $field) {
            if (in_array($field, self::SYSTEM_FIELDS, true) || $meta->isIdentifier($field) || in_array($field, self::SET_ON_PERSIST[$class] ?? [], true)) {
                continue;
            }
            $mapping = $meta->getFieldMapping($field);
            $value = self::value($meta, $entity, $field);
            $nullable = (bool) $mapping->nullable;
            $hasDefault = isset($mapping->options['default']);

            if (null === $value && !$nullable && !$hasDefault && !$meta->isIdentifier($field) && ($meta->versionField ?? null) !== $field) {
                $violations[$field][] = ['resource.field.required', []];
                continue;
            }
            $length = $mapping->length;
            if (is_string($value) && in_array($mapping->type, ['string', 'ascii_string'], true) && null !== $length && mb_strlen($value) > $length) {
                $violations[$field][] = ['resource.field.too_long_max', ['{{ limit }}' => (int) $length]];
            }
        }

        foreach ($meta->getAssociationNames() as $association) {
            if (in_array($association, self::SYSTEM_FIELDS, true) || !$meta->isSingleValuedAssociation($association)) {
                continue;
            }
            $mapping = $meta->getAssociationMapping($association);
            if (!$mapping instanceof ToOneOwningSideMapping) {
                continue;
            }
            $nullable = true;
            foreach ($mapping->joinColumns as $column) {
                $nullable = $nullable && (bool) ($column->nullable ?? true);
            }
            if (!$nullable && null === self::value($meta, $entity, $association)) {
                $violations[$association][] = ['resource.field.required', []];
            }
        }

        return $violations;
    }

    /** Valeur d'une propriété ; une propriété typée jamais initialisée vaut null. */
    private static function value(ClassMetadata $meta, object $entity, string $field): mixed
    {
        try {
            return $meta->getFieldValue($entity, $field);
        } catch (\Error) {
            return null; // propriété typée pas encore initialisée
        }
    }
}
