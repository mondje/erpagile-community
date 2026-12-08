<?php

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\CRM\Domain\Entity\StatusHistory;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/status-stories',
    name: 'app_status-stories_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class StatusHistoryController extends AbstractController
{
    /**
     * @throws \Throwable
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        return $this->listEntitiesByCompany(
            request: $request,
            em: $em,
            entityClass: StatusHistory::class,
        );
    }

    /**
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        // Le contrôle de société manquait ici alors que update() et delete()
        // l'appliquent : l'identifiant seul suffisait à lire l'enregistrement
        // d'une autre société de l'instance.
        $statusHistory = $this->getEntityOr404AndCheckCompany($em, StatusHistory::class, $request->attributes->get('id'), $request);

        return $this->json($statusHistory, context: ['groups' => 'details']);
    }
}
