<?php

declare(strict_types=1);

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\CRM\Domain\Entity\EmailTemplate;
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
 * Modèles d'email.
 *
 * La ressource n'était exposée qu'en lecture, via /api/campaigns/email-templates.
 * Or une campagne exige un modèle : sur une installation neuve, sans aucun modèle
 * et sans moyen d'en créer, aucune campagne n'était possible. Ce contrôleur ouvre
 * le cycle complet sur sa propre racine.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/crm/email-templates',
    name: 'app_email_templates_',
    requirements: ['id' => '^[0-9a-fA-F]{8}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{12}$']
)]
class EmailTemplateController extends AbstractController
{
    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        return $this->listEntitiesByCompany($request, $em, EmailTemplate::class);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_email_templates', 'crm');
        $data = json_decode($request->getContent(), true) ?: [];

        $template = $this->edit(new EmailTemplate(), $data);
        $template->setCompany($this->resolveCompanyOrThrow($request, $em));

        if (null !== ($response = $this->validate($template, null, ['Create']))) {
            return $response;
        }

        $em->persist($template);
        $em->flush();

        return $this->json($template, 201, context: ['groups' => 'summary']);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $template = $this->getEntityOr404AndCheckCompany($em, EmailTemplate::class, $request->attributes->get('id'), $request);

        return $this->json($template, context: ['groups' => ['summary', 'details']]);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    public function update(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('update_email_templates', 'crm');
        $template = $this->getEntityOr404AndCheckCompany($em, EmailTemplate::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?: [];
        $template = $this->edit($template, $data);

        if (null !== ($response = $this->validate($template, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($template, context: ['groups' => ['summary', 'details']]);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_email_templates', 'crm');
        $template = $this->getEntityOr404AndCheckCompany($em, EmailTemplate::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($template);
            $em->flush();
        } catch (\Throwable $e) {
            // Une campagne référence son modèle : la suppression échoue tant
            // qu'une campagne l'utilise, et le message doit le dire.
            $this->logErr($e, ['email_template_id' => $template->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $template->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }
}
