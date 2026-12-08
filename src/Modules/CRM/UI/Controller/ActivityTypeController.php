<?php

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\CRM\Domain\Entity\ActivityType;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/activities-types',
    name: 'app_activities-types_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class ActivityTypeController extends AbstractController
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
            entityClass: ActivityType::class,
        );
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_activity_types', 'crm');
        $data = json_decode($request->getContent(), true);
        $activityType = $this->edit(new ActivityType(), $data);

        $company = $this->resolveCompanyOrThrow($request, $em);
        $activityType->setCompany($company);

        if (null !== ($response = $this->validate($activityType, null, ['Create']))) {
            return $response;
        }

        $em->persist($activityType);
        $em->flush();

        return $this->json($activityType, 201);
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
        $activityType = $this->getEntityOr404AndCheckCompany($em, ActivityType::class, $request->attributes->get('id'), $request);

        return $this->json($activityType);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    public function update(Request $request, ActivityType $activityType, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('update_activity_types', 'crm');
        // Fetch the entity and check if it belongs to the company of the request
        $activityType = $this->getEntityOr404AndCheckCompany($em, ActivityType::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true);
        $activityType = $this->edit($activityType, $data);

        if (null !== ($response = $this->validate($activityType, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($activityType, 200);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, ActivityType $activityType, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_activity_types', 'crm');
        // Fetch the entity and check if it belongs to the company of the request
        $activityType = $this->getEntityOr404AndCheckCompany($em, ActivityType::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($activityType);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, [['department_id' => $activityType->getId()]]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $activityType->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }
}
