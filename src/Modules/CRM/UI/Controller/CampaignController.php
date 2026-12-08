<?php

declare(strict_types=1);

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\CRM\Application\Service\CampaignService;
use App\Modules\CRM\Application\Service\CustomerService;
use App\Modules\CRM\Domain\Entity\Campaign;
use App\Modules\CRM\Domain\Entity\Contact;
use App\Modules\CRM\Domain\Entity\EmailTemplate;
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
    path: '/api/campaigns',
    name: 'app_campaigns_',
    requirements: ['id' => '^[0-9a-fA-F]{8}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{12}$']
)]
class CampaignController extends AbstractController
{
    private CampaignService $campaignService;
    private CustomerService $customerService;

    public function __construct(CampaignService $campaignService, CustomerService $customerService)
    {
        $this->campaignService = $campaignService;
        $this->customerService = $customerService;
    }

    /**
     * List campaigns with optional filtering.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $company = $this->resolveCompanyOrThrow($request, $em);
        $status = $request->query->get('status');

        if ($status) {
            $campaigns = $this->campaignService->getCampaignsByStatus($status);
        } else {
            $campaigns = $this->campaignService->getAllCampaigns();
        }

        // Filter by company
        $companyCampaigns = [];
        foreach ($campaigns as $campaign) {
            if ($campaign->getCompany()->getId() === $company->getId()) {
                $companyCampaigns[] = $campaign;
            }
        }

        return $this->json($companyCampaigns, context: ['groups' => 'summary']);
    }

    /**
     * Create a new campaign.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_campaigns', 'crm');
        $data = json_decode($request->getContent(), true) ?: [];

        $campaign = new Campaign();

        $campaign = $this->editCampaign($campaign, $data, $request, $em);

        if (null !== ($response = $this->validate($campaign, null, ['Create']))) {
            return $response;
        }

        $em->persist($campaign);
        $em->flush();

        return $this->json($campaign, 201, context: ['groups' => 'summary']);
    }

    /**
     * Read a campaign.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $campaign = $this->getEntityOr404AndCheckCompany($em, Campaign::class, $request->attributes->get('id'), $request);

        return $this->json($campaign, context: ['groups' => 'details']);
    }

    /**
     * Update a campaign.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    public function update(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('update_campaigns', 'crm');
        $campaign = $this->getEntityOr404AndCheckCompany($em, Campaign::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?: [];
        $campaign = $this->editCampaign($campaign, $data, $request, $em);

        if (null !== ($response = $this->validate($campaign, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($campaign);
    }

    /**
     * Delete a campaign.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_campaigns', 'crm');
        $campaign = $this->getEntityOr404AndCheckCompany($em, Campaign::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($campaign);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, ['campaign_id' => $campaign->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $campaign->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    /**
     * Add target contacts to a campaign.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}/contacts', name: 'add_contacts', methods: ['POST'])]
    public function addContacts(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_campaigns', 'crm');
        $campaign = $this->getEntityOr404AndCheckCompany($em, Campaign::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?: [];
        $contactIds = $data['contactIds'] ?? [];

        $contacts = [];
        foreach ($contactIds as $contactId) {
            $contact = $this->getEntityOr404AndCheckCompany($em, Contact::class, $contactId, $request);
            $contacts[] = $contact;
        }

        $this->campaignService->addTargetContacts($campaign, $contacts);

        return $this->json($campaign, context: ['groups' => 'details']);
    }

    /**
     * Remove target contacts from a campaign.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}/contacts', name: 'remove_contacts', methods: ['DELETE'])]
    public function removeContacts(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_campaigns', 'crm');
        $campaign = $this->getEntityOr404AndCheckCompany($em, Campaign::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?: [];
        $contactIds = $data['contactIds'] ?? [];

        $contacts = [];
        foreach ($contactIds as $contactId) {
            $contact = $this->getEntityOr404AndCheckCompany($em, Contact::class, $contactId, $request);
            $contacts[] = $contact;
        }

        $this->campaignService->removeTargetContacts($campaign, $contacts);

        return $this->json($campaign, context: ['groups' => 'details']);
    }

    /**
     * Send a campaign.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}/send', name: 'send', methods: ['POST'])]
    public function send(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_campaigns', 'crm');
        $campaign = $this->getEntityOr404AndCheckCompany($em, Campaign::class, $request->attributes->get('id'), $request);

        $result = $this->campaignService->sendCampaign($campaign);

        if (!$result['success']) {
            return $this->json([
                'title' => 'Bad request',
                'violations' => ['send' => [$result['message']]],
            ], 400);
        }

        $em->flush();

        return $this->json($result);
    }

    /**
     * Pause a campaign.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}/pause', name: 'pause', methods: ['POST'])]
    public function pause(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_campaigns', 'crm');
        $campaign = $this->getEntityOr404AndCheckCompany($em, Campaign::class, $request->attributes->get('id'), $request);

        $this->campaignService->pauseCampaign($campaign);
        $em->flush();

        return $this->json($campaign, context: ['groups' => 'details']);
    }

    /**
     * Resume a campaign.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}/resume', name: 'resume', methods: ['POST'])]
    public function resume(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_campaigns', 'crm');
        $campaign = $this->getEntityOr404AndCheckCompany($em, Campaign::class, $request->attributes->get('id'), $request);

        $this->campaignService->resumeCampaign($campaign);
        $em->flush();

        return $this->json($campaign, context: ['groups' => 'details']);
    }

    /**
     * Complete a campaign.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}/complete', name: 'complete', methods: ['POST'])]
    public function complete(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_campaigns', 'crm');
        $campaign = $this->getEntityOr404AndCheckCompany($em, Campaign::class, $request->attributes->get('id'), $request);

        $this->campaignService->completeCampaign($campaign);
        $em->flush();

        return $this->json($campaign, context: ['groups' => 'details']);
    }

    /**
     * Get available email templates for campaign creation.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/email-templates', name: 'email_templates', methods: ['GET'])]
    public function getEmailTemplates(Request $request, EntityManagerInterface $em): Response
    {
        $company = $this->resolveCompanyOrThrow($request, $em);

        $templates = $em->getRepository(EmailTemplate::class)->findBy(['company' => $company]);

        return $this->json($templates, context: ['groups' => 'summary']);
    }

    /**
     * Helper method to edit a Campaign entity.
     */
    protected function editCampaign(Campaign $campaign, array $data, Request $request, EntityManagerInterface $em): object
    {
        // Handle basic fields
        if (isset($data['name'])) {
            $campaign->setName($data['name']);
        }
        if (isset($data['description'])) {
            $campaign->setDescription($data['description']);
        }
        if (isset($data['startDate'])) {
            $campaign->setStartDate(new \DateTimeImmutable($data['startDate']));
        }
        if (isset($data['endDate']) && null !== $data['endDate']) {
            $campaign->setEndDate(new \DateTimeImmutable($data['endDate']));
        } elseif (isset($data['endDate']) && null === $data['endDate']) {
            $campaign->setEndDate(null);
        }
        if (isset($data['emailTemplateId'])) {
            $emailTemplate = $this->referencedEntityOrThrow($em, EmailTemplate::class, $data['emailTemplateId'], $request);
            $campaign->setEmailTemplate($emailTemplate);
        }

        // Set company
        $company = $this->resolveCompanyOrThrow($request, $em);
        $campaign->setCompany($company);

        return $campaign;
    }
}
