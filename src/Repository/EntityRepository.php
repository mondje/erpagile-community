<?php

namespace App\Repository;

use Doctrine\ORM\EntityRepository as BaseEntityRepository;
use Doctrine\ORM\Utility\PersisterHelper;

/**
 * @author Ernest KOUASSI<ernest.kouassi@veone.net>
 */
class EntityRepository extends BaseEntityRepository
{
    public function __construct($entityManager, $entityName)
    {
        // Get the class metadata for the entity
        $metadata = $entityManager->getClassMetadata($entityName);
        // Call parent constructor with entity manager and metadata
        parent::__construct($entityManager, $metadata);
    }

    public function deleteBy(array $criteria = []): void
    {
        $builder = $this->createQueryBuilder('r')
            ->delete($this->_entityName, 'r');

        foreach ($criteria as $field => $value) {
            $types = PersisterHelper::getTypeOfField($field, $this->_class, $this->_em);
            $builder->andWhere(sprintf('%1$s.%2$s = :%2$s', 'r', $field));
            $builder->setParameter($field, $value, $types[0]);
        }

        $builder->getQuery()
            ->execute();
    }
}
