<?php

namespace App\Controller;

use App\Entity\Department;
use App\Entity\User;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/departments',
    name: 'app_departments_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class DepartmentController extends AbstractController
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
            entityClass: Department::class,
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
        $this->denyAccessUnlessGranted(attribute: 'create_department', subject: 'hr');

        $data = json_decode($request->getContent(), associative: true);

        $department = $this->editDepartment(new Department(), $data, $em, $request);

        if (null !== ($response = $this->validate($department, null, ['Create']))) {
            return $response;
        }

        $em->persist($department);
        $em->flush();

        return $this->json($department, status: 201);
    }

    /**
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted(attribute: 'read_department', subject: 'hr');
        // Fetch the entity and check if it belongs to the company of the request
        $department = $this->getEntityOr404AndCheckCompany($em, Department::class, $request->attributes->get(key: 'id'), $request);

        return $this->json($department);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    public function update(Request $request, Department $department, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted(attribute: 'edit_department', subject: 'hr');
        // Fetch the entity and check if it belongs to the company of the request
        $department = $this->getEntityOr404AndCheckCompany($em, Department::class, $request->attributes->get(key: 'id'), $request);

        $data = json_decode($request->getContent(), associative: true);
        $department = $this->editDepartment($department, $data, $em, $request);

        if (null !== ($response = $this->validate($department, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($department, status: 200);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, Department $department, EntityManagerInterface $em): Response
    {
        // Fetch the entity and check if it belongs to the company of the request
        $department = $this->getEntityOr404AndCheckCompany($em, Department::class, $request->attributes->get(key: 'id'), $request);

        try {
            $em->remove($department);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, [['department_id' => $department->getId()]]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $department->getId()], 'errors'), $e);
        }

        return new JsonResponse(data: null, status: 204);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function editDepartment(Department $department, array $requestContent, EntityManagerInterface $em, Request $request): object
    {
        $department = $this->edit($department, $requestContent);

        if (isset($requestContent['managerId'])) {
            $manager = $em->getRepository(User::class)->find($requestContent['managerId']);

            if (!$manager) {
                throw new NotFoundHttpException($this->json(['message' => $this->getTranslator()->trans('http_error.not_found', ['%id%' => $requestContent['managerId']], 'errors')], 404));
            }

            $department->setManager($manager);
        }

        $company = $this->resolveCompanyOrThrow($request, $em);
        $department->setCompany($company);

        return $department;
    }
}
