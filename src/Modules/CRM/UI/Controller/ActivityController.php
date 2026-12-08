<?php

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\CRM\Domain\Entity\Activity;
use App\Modules\CRM\Domain\Entity\ActivityType;
use App\Modules\CRM\Domain\Entity\Opportunity;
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
    path: '/api/activities',
    name: 'app_activities_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class ActivityController extends AbstractController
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
            entityClass: Activity::class,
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
        $this->denyAccessUnlessGranted('create_activities', 'crm');
        $data = json_decode($request->getContent(), true) ?? [];

        $activity = new Activity();
        $activity = $this->editActivity($activity, $request, $data, $em);

        if (null !== ($response = $this->validate($activity, null, ['Create']))) {
            return $response;
        }

        $em->persist($activity);
        $em->flush();

        return $this->json($activity, 201, context: ['groups' => 'summary']);
    }

    /**
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $activity = $this->getEntityOr404AndCheckCompany($em, Activity::class, $request->attributes->get('id'), $request);

        return $this->json($activity, context: ['groups' => 'details']); // Utilisez 'details' pour plus de données si besoin
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    public function update(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('update_activities', 'crm');
        $activity = $this->getEntityOr404AndCheckCompany($em, Activity::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?? [];
        $activity = $this->editActivity($activity, $request, $data, $em);

        if (null !== ($response = $this->validate($activity, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($activity, 200, context: ['groups' => 'details']); // Utilisez 'details' pour la réponse
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_activities', 'crm');
        $activity = $this->getEntityOr404AndCheckCompany($em, Activity::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($activity);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, [['activity_id' => $activity->getId()]]); // Correction: utilisez activity_id
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $activity->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    /**
     * Helper method to edit an Activity entity and handle its relations (activityType, opportunity, company).
     */
    public function editActivity(Activity $activity, Request $request, array $data, EntityManagerInterface $em)
    {
        if (isset($data['activityTypeId'])) {
            // Référence cloisonnée : sans ce contrôle, un utilisateur peut
            // rattacher à son enregistrement celui d'une autre société.
            $activity->setActivityType($this->referencedEntityOrThrow(
                $em,
                ActivityType::class,
                (string) $data['activityTypeId'],
                $request
            ));
        }

        if (isset($data['opportunityId'])) {
            // Référence cloisonnée : sans ce contrôle, un utilisateur peut
            // rattacher à son enregistrement celui d'une autre société.
            $activity->setOpportunity($this->referencedEntityOrThrow(
                $em,
                Opportunity::class,
                (string) $data['opportunityId'],
                $request
            ));
        }

        $company = $this->resolveCompanyOrThrow($request, $em);

        // Responsable : un utilisateur autorisé sur la société. Le champ était
        // présent dans le formulaire mais jamais lu.
        if (array_key_exists('assignedToId', $data)) {
            $user = $data['assignedToId'] && \Symfony\Component\Uid\Uuid::isValid((string) $data['assignedToId']) ? $em->getRepository(\App\Entity\User::class)->find((string) $data['assignedToId']) : null;
            if ($data['assignedToId'] && (null === $user || !$user->isAuthorizedForCompany($company))) {
                throw $this->createNotFoundException($this->getTranslator()->trans('resource.relation.not_found', [], 'validators'));
            }
            $activity->setAssignedTo($user);
            unset($data['assignedToId']);
        }

        $activity = $this->edit($activity, $data);

        $activity->setCompany($company);

        return $activity;
    }
}
