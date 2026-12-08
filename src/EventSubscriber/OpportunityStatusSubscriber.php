<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Modules\CRM\Domain\Entity\Opportunity;
use App\Modules\CRM\Domain\Entity\StatusHistory;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;

/**
 * Journalise chaque changement de statut d'une opportunité.
 *
 * Cette classe implémentait Doctrine\Common\EventSubscriber et se déclarait avec
 * le tag `doctrine.event_subscriber`. Le bridge Symfony/Doctrine ne traite plus
 * ce tag : le service était supprimé du conteneur comme inutilisé
 * (« Removed service …; reason: unused » dans le journal du compilateur), donc
 * l'écouteur n'a jamais tourné et aucun historique n'a jamais été écrit.
 * L'attribut AsDoctrineListener est le remplaçant, et il nomme l'événement de
 * façon vérifiable plutôt que par une méthode de convention.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[AsDoctrineListener(event: Events::onFlush)]
class OpportunityStatusSubscriber
{
    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();

        if (!$em instanceof EntityManagerInterface) {
            return;
        }

        $uow = $em->getUnitOfWork();

        foreach ($uow->getScheduledEntityUpdates() as $entity) {
            if (!$entity instanceof Opportunity) {
                continue;
            }

            if (!isset($uow->getEntityChangeSet($entity)['status'])) {
                continue;
            }

            // L'auteur du changement n'est pas repris ici : le trait Blamable
            // renseigne createdBy sur l'historique, et exiger un utilisateur
            // connecté ferait perdre l'entrée lors d'un changement déclenché
            // par une commande ou un message asynchrone.
            $history = new StatusHistory();
            $history
                ->setStatus($entity->getStatus())
                ->setOpportunity($entity)
                ->setCompany($entity->getCompany());

            $em->persist($history);

            // Dans onFlush, persist() ne planifie rien : c'est computeChangeSet
            // qui inscrit l'insertion dans l'unité de travail en cours.
            $uow->computeChangeSet($em->getClassMetadata(StatusHistory::class), $history);
        }
    }
}
