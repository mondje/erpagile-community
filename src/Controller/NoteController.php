<?php

namespace App\Controller;

use App\Entity\Note;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Annotation\Route;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/notes',
    name: 'app_notes_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class NoteController extends AbstractController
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
            entityClass: Note::class,
        );
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $data = json_decode($request->getContent(), true);
        $note = $this->edit(new Note(), $data);

        $company = $this->resolveCompanyOrThrow($request, $em);
        $note->setCompany($company);

        if (null !== ($response = $this->validate($note, null, ['Create']))) {
            return $response;
        }

        $em->persist($note);
        $em->flush();

        return $this->json($note, 201, context: ['groups' => 'summary']);
    }

    /**
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $note = $this->getEntityOr404AndCheckCompany($em, Note::class, $request->attributes->get('id'), $request);

        return $this->json($note);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     */
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    public function update(Request $request, Note $note, EntityManagerInterface $em): Response
    {
        // Fetch the entity and check if it belongs to the company of the request
        $note = $this->getEntityOr404AndCheckCompany($em, Note::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true);
        $note = $this->edit($note, $data);

        if (null !== ($response = $this->validate($note, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($note);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, Note $note, EntityManagerInterface $em): Response
    {
        // Fetch the entity and check if it belongs to the company of the request
        $note = $this->getEntityOr404AndCheckCompany($em, Note::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($note);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, ['note_id' => $note->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $note->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }
}
