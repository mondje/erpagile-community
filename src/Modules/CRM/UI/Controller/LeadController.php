<?php

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\CRM\Application\Service\LeadService;
use App\Modules\CRM\Domain\Entity\Lead;
use App\Routing\RouteRequirements;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Annotation\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/crm/leads',
    name: 'app_crm_leads_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class LeadController extends AbstractController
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
            entityClass: Lead::class,
        );
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, LeadService $leadService, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_leads', 'crm');
        $data = json_decode($request->getContent(), true) ?: [];

        $lead = new Lead();
        $lead->setFirstName($data['firstName']);
        $lead->setLastName($data['lastName']);
        $lead->setEmail($data['email']);

        if (isset($data['phone'])) {
            $lead->setPhone($data['phone']);
        }

        if (isset($data['phone2'])) {
            $lead->setPhone2($data['phone2']);
        }

        if (isset($data['jobTitle'])) {
            $lead->setJobTitle($data['jobTitle']);
        }

        if (isset($data['website'])) {
            $lead->setWebsite($data['website']);
        }

        if (isset($data['description'])) {
            $lead->setDescription($data['description']);
        }

        if (isset($data['source'])) {
            $lead->setSource($data['source']);
        }

        if (isset($data['estimatedValue'])) {
            $lead->setEstimatedValue($data['estimatedValue']);
        }

        if (isset($data['expectedCloseDate'])) {
            $lead->setExpectedCloseDate(new \DateTimeImmutable($data['expectedCloseDate']));
        }

        // Resolve and set company
        $company = $this->resolveCompanyOrThrow($request, $em);
        $lead->setCompany($company);

        // Calculate initial lead score
        $score = $this->calculateLeadScore($lead);
        $lead->setScore($score);

        if (null !== ($response = $this->validate($lead, null, ['Create']))) {
            return $response;
        }

        $em->persist($lead);
        $em->flush();

        return $this->json($lead, 201, context: ['groups' => 'summary']);
    }

    /**
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $lead = $this->getEntityOr404AndCheckCompany($em, Lead::class, $request->attributes->get('id'), $request);

        return $this->json($lead, context: ['groups' => ['summary', 'details']]);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH'])]
    public function update(Request $request, EntityManagerInterface $em, LeadService $leadService): Response
    {
        $this->denyAccessUnlessGranted('update_leads', 'crm');
        $lead = $this->getEntityOr404AndCheckCompany($em, Lead::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?: [];
        $lead = $leadService->updateLead($lead, $data);

        if (null !== ($response = $this->validate($lead, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($lead, 200, context: ['groups' => ['summary', 'details']]);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_leads', 'crm');
        $lead = $this->getEntityOr404AndCheckCompany($em, Lead::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($lead);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, [['lead_id' => $lead->getId()]]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $lead->getId()], 'errors'), $e);
        }

        return $this->json(null, 204);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/{id}/convert', name: 'convert', methods: ['POST'])]
    public function convertToOpportunity(Request $request, EntityManagerInterface $em, LeadService $leadService): Response
    {
        $this->denyAccessUnlessGranted('create_opportunities', 'crm');
        $lead = $this->getEntityOr404AndCheckCompany($em, Lead::class, $request->attributes->get('id'), $request);

        $leadService->convertLeadToOpportunity($lead);

        return $this->json($lead, context: ['groups' => ['summary', 'details']]);
    }

    /**
     * Calculate lead score based on various factors.
     */
    private function calculateLeadScore(Lead $lead): int
    {
        $score = 0;

        // Basic scoring logic - can be enhanced
        if ($lead->getPhone()) {
            $score += 10;
        }

        if ($lead->getPhone2()) {
            $score += 5;
        }

        if ($lead->getJobTitle()) {
            $score += 10;
        }

        if ($lead->getWebsite()) {
            $score += 10;
        }

        if ($lead->getSource()) {
            $score += 10;
        }

        if ($lead->getEstimatedValue()) {
            $score += 20;
        }

        if ($lead->getExpectedCloseDate()) {
            $score += 15;
        }

        // Ensure score is between 0-100
        return min(100, max(0, $score));
    }
}
