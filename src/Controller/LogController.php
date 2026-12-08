<?php

namespace App\Controller;

use App\Entity\Log;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: 'api/logs',
    name: 'app_logs',
    requirements: ['id' => '^[0-9a-fA-F]{8}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{12}$']
)]
class LogController extends AbstractController
{
    /**
     * @throws \Throwable
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        // Ancien journal libre : réservé à l'administration (le journal d'audit est /api/audit).
        $this->denyAccessUnlessGranted('manage_audit', 'admin');

        return $this->listEntitiesByCompany(
            request: $request,
            em: $em,
            entityClass: Log::class,
        );
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em, ValidatorInterface $validator): Response
    {
        // Ancien journal libre : réservé à l'administration (le journal d'audit est /api/audit).
        $this->denyAccessUnlessGranted('manage_audit', 'admin');
        $data = json_decode($request->getContent(), true);
        $log = $this->edit(new Log(), $data);

        $company = $this->resolveCompanyOrThrow($request, $em);
        $log->setCompany($company);

        if (null !== ($response = $this->validate($log, null, ['Create']))) {
            return $response;
        }

        $em->persist($log);
        $em->flush();

        return $this->json($log, 201, context: ['groups' => 'summary']);
    }

    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        // Ancien journal libre : réservé à l'administration (le journal d'audit est /api/audit).
        $this->denyAccessUnlessGranted('manage_audit', 'admin');
        $log = $this->getEntityOr404AndCheckCompany($em, Log::class, $request->attributes->get('id'), $request);

        return $this->json($log);
    }

    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, Log $log, EntityManagerInterface $em): Response
    {
        // Ancien journal libre : réservé à l'administration (le journal d'audit est /api/audit).
        $this->denyAccessUnlessGranted('manage_audit', 'admin');
        // Fetch the entity and check if it belongs to the company of the request
        $log = $this->getEntityOr404AndCheckCompany($em, Log::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($log);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, ['log_id' => $log->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $log->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }
}
