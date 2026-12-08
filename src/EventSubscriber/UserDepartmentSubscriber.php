<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\Department;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Event\PostFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Tient à jour le nombre d'employés d'un département.
 *
 * Trois défauts se cumulaient et rendaient ce compteur toujours nul. La classe
 * se déclarait avec le tag `doctrine.event_subscriber`, que le bridge
 * Symfony/Doctrine ne traite plus : le service était supprimé du conteneur comme
 * inutilisé. Ses méthodes attendaient deux arguments là où Doctrine n'en passe
 * qu'un. Et elles appelaient User::getDepartment(), qui n'existe pas :
 * l'appartenance est une relation plusieurs-à-plusieurs, `departments`.
 *
 * Le compteur est recalculé et non incrémenté. Une relation
 * plusieurs-à-plusieurs ne figure pas dans le jeu de changements d'une entité —
 * elle apparaît comme une mise à jour de collection —, et un compteur qui se
 * contente d'additionner dérive dès qu'une écriture lui échappe. Recalculer
 * corrige aussi les valeurs déjà fausses.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsDoctrineListener(event: Events::onFlush)]
#[AsDoctrineListener(event: Events::postFlush)]
class UserDepartmentSubscriber
{
    /** @var array<string, true> identifiants des départements à recalculer */
    private array $pending = [];

    /**
     * Repère les départements touchés pendant que l'unité de travail décrit
     * encore ce qui change.
     */
    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();

        if (!$em instanceof EntityManagerInterface) {
            return;
        }

        $uow = $em->getUnitOfWork();

        foreach ([...$uow->getScheduledEntityInsertions(), ...$uow->getScheduledEntityDeletions()] as $entity) {
            if ($entity instanceof User) {
                $this->rememberAll($entity->getDepartments());
            }
        }

        // Ajout ou retrait d'un département sur un utilisateur existant : les
        // deux côtés comptent, celui d'avant comme celui d'après.
        foreach ($uow->getScheduledCollectionUpdates() as $collection) {
            if (!$collection->getOwner() instanceof User) {
                continue;
            }

            $this->rememberAll($collection);
            $this->rememberAll($collection->getSnapshot());
        }

        foreach ($uow->getScheduledCollectionDeletions() as $collection) {
            if ($collection->getOwner() instanceof User) {
                $this->rememberAll($collection->getSnapshot());
            }
        }
    }

    /**
     * Recalcule après coup : la table de jointure n'est écrite qu'au flush, donc
     * un décompte fait plus tôt lirait l'état précédent.
     */
    public function postFlush(PostFlushEventArgs $args): void
    {
        if ([] === $this->pending) {
            return;
        }

        $ids = array_keys($this->pending);
        $this->pending = [];

        $connection = $args->getObjectManager()->getConnection();
        $placeholders = implode(', ', array_fill(0, count($ids), '?'));

        // Écriture en SQL direct : un flush déclenché ici rappellerait cet
        // écouteur, et la valeur se lit de toute façon depuis la table de
        // jointure, pas depuis les entités chargées.
        $connection->executeStatement(
            sprintf(
                'UPDATE departments d SET employees_count = ('
                .'SELECT COUNT(*) FROM user_departments ud WHERE ud.department_id = d.id'
                .') WHERE d.id IN (%s)',
                $placeholders
            ),
            $ids
        );
    }

    /**
     * @param iterable<mixed> $departments
     */
    private function rememberAll(iterable $departments): void
    {
        foreach ($departments as $department) {
            if ($department instanceof Department && null !== $department->getId()) {
                $this->pending[(string) $department->getId()] = true;
            }
        }
    }
}
