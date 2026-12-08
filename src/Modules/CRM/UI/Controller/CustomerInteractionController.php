<?php

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Entity\Company;
use App\Modules\CRM\Domain\Entity\Contact;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\CustomerInteraction;
use App\Modules\CRM\Domain\Entity\Lead;
use App\Modules\CRM\Domain\Entity\Opportunity;
use App\Modules\CRM\Domain\Entity\User;
use App\Routing\RouteRequirements;
use App\Shared\Enum\InteractionType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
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
    path: '/api/crm/customer-interactions',
    name: 'app_crm_customer_interactions_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class CustomerInteractionController extends AbstractController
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
            entityClass: CustomerInteraction::class,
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
        $this->denyAccessUnlessGranted('create_interactions', 'crm');
        $data = json_decode($request->getContent(), true) ?? [];

        $interaction = new CustomerInteraction();
        $interaction = $this->editInteraction($interaction, $request, $data, $em);

        if (null !== ($response = $this->validate($interaction, null, ['Create']))) {
            return $response;
        }

        $em->persist($interaction);
        $em->flush();

        return $this->json($interaction, 201, context: ['groups' => 'summary']);
    }

    /**
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $interaction = $this->getEntityOr404AndCheckCompany($em, CustomerInteraction::class, $request->attributes->get('id'), $request);

        return $this->json($interaction, context: ['groups' => ['summary', 'details']]);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    public function update(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('update_interactions', 'crm');
        $interaction = $this->getEntityOr404AndCheckCompany($em, CustomerInteraction::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?? [];
        $interaction = $this->editInteraction($interaction, $request, $data, $em);

        if (null !== ($response = $this->validate($interaction, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($interaction);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_interactions', 'crm');
        $interaction = $this->getEntityOr404AndCheckCompany($em, CustomerInteraction::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($interaction);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, [['interaction_id' => $interaction->getId()]]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $interaction->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    /**
     * Helper method to edit a CustomerInteraction entity and handle its relations.
     */
    public function editInteraction(CustomerInteraction $interaction, Request $request, array $data, EntityManagerInterface $em)
    {
        // Le type arrive en chaîne et la propriété est typée InteractionType :
        // l'affectation générique levait « Expected argument of type
        // InteractionType, string given » et toute création d'interaction
        // répondait 500. L'ancienne version se contentait de réassigner la valeur
        // à elle-même dans un try/catch, en comptant sur un setter qui ne
        // convertit pas.
        if (isset($data['type']) && !$data['type'] instanceof InteractionType) {
            $type = InteractionType::tryFrom((string) $data['type']);

            if (null === $type) {
                throw new BadRequestException($this->getTranslator()->trans('customer_interaction.type.invalid', [], 'validators'));
            }

            $data['type'] = $type;
        }

        // Handle customer relation
        if (isset($data['customerId'])) {
            // Référence cloisonnée : sans ce contrôle, un utilisateur peut
            // rattacher à son enregistrement celui d'une autre société.
            $interaction->setCustomer($this->referencedEntityOrThrow(
                $em,
                Customer::class,
                (string) $data['customerId'],
                $request
            ));
        }

        // Handle contact relation
        if (isset($data['contactId'])) {
            // Référence cloisonnée : sans ce contrôle, un utilisateur peut
            // rattacher à son enregistrement celui d'une autre société.
            $interaction->setContact($this->referencedEntityOrThrow(
                $em,
                Contact::class,
                (string) $data['contactId'],
                $request
            ));
        }

        // Handle lead relation
        if (isset($data['leadId'])) {
            // Référence cloisonnée : sans ce contrôle, un utilisateur peut
            // rattacher à son enregistrement celui d'une autre société.
            $interaction->setLead($this->referencedEntityOrThrow(
                $em,
                Lead::class,
                (string) $data['leadId'],
                $request
            ));
        }

        // Handle opportunity relation
        if (isset($data['opportunityId'])) {
            // Référence cloisonnée : sans ce contrôle, un utilisateur peut
            // rattacher à son enregistrement celui d'une autre société.
            $interaction->setOpportunity($this->referencedEntityOrThrow(
                $em,
                Opportunity::class,
                (string) $data['opportunityId'],
                $request
            ));
        }

        // Handle assignedTo relation
        if (isset($data['assignedToId'])) {
            $assignedTo = $em->getRepository(User::class)->find($data['assignedToId']);

            if (!$assignedTo) {
                return $this->json(['error' => $this->getTranslator()->trans('http_error.not_found', ['%id%' => $data['assignedToId']], 'errors')], 404);
            }

            $interaction->setAssignedTo($assignedTo);
        }

        // Handle company resolution
        $interaction = $this->edit($interaction, $data);

        $company = $this->resolveCompanyOrThrow($request, $em);
        $interaction->setCompany($company);

        return $interaction;
    }
}
