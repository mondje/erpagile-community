<?php

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Core\View\EnumLabelResolver;
use App\Entity\Company;
use App\Entity\User;
use App\Modules\CRM\Application\Service\OpportunityService;
use App\Modules\CRM\Domain\Entity\Contact;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\Opportunity;
use App\Shared\Enum\OpportunityStage;
use App\Shared\Enum\OpportunityStatus;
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
    path: '/api/crm/opportunities',
    name: 'app_opportunities_'
)]
class OpportunityController extends AbstractController
{
    /**
     * @throws \Throwable
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_opportunities', 'crm');
        ['page' => $page, 'limit' => $limit, 'offset' => $offset] = $this->getPaginationParams($request);
        if ($request->query->getBoolean('export')) {
            [$page, $limit, $offset] = [1, 5000, 0];
        }

        $qb = $em->createQueryBuilder()->select('o')->from(Opportunity::class, 'o')->leftJoin('o.customer', 'cu');
        try {
            $qb->andWhere('o.company = :company')->setParameter('company', $this->resolveCompanyOrThrow($request, $em));
        } catch (\Throwable $e) {
            if (!$this->getUserOrThrow()->isAdmin()) {
                throw $e;
            }
        }

        // « Mes opportunités » : celles dont je suis responsable, ou que j'ai créées sans responsable.
        if ($request->query->getBoolean('mine')) {
            $qb->andWhere('o.assignedTo = :me OR (o.assignedTo IS NULL AND o.createdBy = :me)')->setParameter('me', $this->getUserOrThrow());
        }
        if ('' !== trim($q = (string) ($request->query->get('q') ?? $request->query->get('search')))) {
            $qb->andWhere('LOWER(o.title) LIKE :q OR LOWER(cu.name) LIKE :q')->setParameter('q', '%'.mb_strtolower(addcslashes(trim($q), '%_')).'%');
        }
        foreach (['status' => OpportunityStatus::class, 'stage' => OpportunityStage::class] as $param => $enum) {
            if (null !== ($case = $enum::tryFrom((string) $request->query->get($param)))) {
                $qb->andWhere("o.{$param} = :{$param}")->setParameter($param, $case);
            }
        }
        if (\Symfony\Component\Uid\Uuid::isValid($customer = (string) $request->query->get('customerId'))) {
            $qb->andWhere('cu.id = :customer')->setParameter('customer', $customer);
        }

        $sortable = ['createdAt' => 'o.createdAt', 'title' => 'o.title', 'estimatedValue' => 'o.estimatedValue', 'expectedClosingDate' => 'o.expectedClosingDate', 'probability' => 'o.probability', 'customer.name' => 'cu.name'];
        $sort = $sortable[(string) $request->query->get('sort')] ?? 'o.createdAt';
        $direction = 'asc' === strtolower((string) $request->query->get('direction')) ? 'ASC' : 'DESC';
        $qb->orderBy($sort, $direction)->addOrderBy('o.id', 'ASC');

        $total = (int) (clone $qb)->select('COUNT(o.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $items = $qb->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getResult();

        return $this->jsonPaginated($items, $total, $page, $limit, ['groups' => ['summary']]);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em, OpportunityService $opportunityService): Response
    {
        $this->denyAccessUnlessGranted('create_opportunities', 'crm');
        $data = json_decode($request->getContent(), associative: true);
        $opportunity = $this->editOpportunity(new Opportunity(), $request, $data, $em);
        if (null === $opportunity->getCurrency()) {
            $opportunity->setCurrency(\App\Core\Localization\Localization::currency($this->resolveCompanyOrThrow($request, $em)));
        }

        // Set probability based on stage if not explicitly provided
        if (!isset($data['probability'])) {
            $opportunityService->updateProbabilityByStage($opportunity);
        }

        if (null !== ($response = $this->validate($opportunity, constraint: null, groups: ['Create']))) {
            return $response;
        }

        $em->persist($opportunity);
        $em->flush();

        return $this->json($opportunity, status: 201, context: ['groups' => 'summary']);
    }

    /**
     * Étapes du pipeline, pour les colonnes du kanban et les listes déroulantes
     * des descripteurs de vues (groupEndpoint et champs select "stage").
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/stages', name: 'stages', methods: ['GET'])]
    public function getStages(Request $request, EnumLabelResolver $enumLabels): Response
    {
        // Les libellés viennent du catalogue de traduction, dans la langue de la
        // requête : ucfirst(str_replace(...)) rendait « Prospecting » quelle que
        // soit la langue, et ne pouvait pas donner « Prospection ».
        $labels = $enumLabels->labels('opportunity_stage', $request->getLocale());

        $stages = [];

        foreach ($labels as $value => $label) {
            $stages[] = ['value' => $value, 'label' => $label];
        }

        return $this->json($stages);
    }

    /**
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $opportunity = $this->getEntityOr404AndCheckCompany($em, Opportunity::class, $request->attributes->get(key: 'id'), $request);

        return $this->json($opportunity, context: ['groups' => ['summary', 'details']]);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    public function update(Request $request, Opportunity $opportunity, EntityManagerInterface $em, OpportunityService $opportunityService): Response
    {
        $this->denyAccessUnlessGranted('update_opportunities', 'crm');
        // Fetch the entity and check if it belongs to the company of the request
        $opportunity = $this->getEntityOr404AndCheckCompany($em, Opportunity::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true);
        $opportunity = $this->editOpportunity($opportunity, $request, $data, $em);

        // Set probability based on stage if not explicitly provided
        if (!isset($data['probability'])) {
            $opportunityService->updateProbabilityByStage($opportunity);
        }

        if (null !== ($response = $this->validate($opportunity, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($opportunity);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, Opportunity $opportunity, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_opportunities', 'crm');
        // Fetch the entity and check if it belongs to the company of the request
        $opportunity = $this->getEntityOr404AndCheckCompany($em, Opportunity::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($opportunity);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, ['opportunity_id' => $opportunity->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $opportunity->getId()], 'errors'), $e);
        }

        return $this->json(data: null, status: 204);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function editOpportunity(Opportunity $opportunity, Request $request, array $data, EntityManagerInterface $em): object
    {
        if (isset($data['status'])) {
            try {
                $data['status'] = OpportunityStatus::from($data['status']); // Convert string to Enum case
            } catch (\ValueError $e) {
                throw new \Symfony\Component\HttpFoundation\Exception\BadRequestException($this->getTranslator()->trans('opportunity.status.invalid', [], 'validators'), $e->getCode(), $e);
            }
        }

        if (isset($data['stage'])) {
            try {
                $data['stage'] = OpportunityStage::from($data['stage']); // Convert string to Enum case
            } catch (\ValueError $e) {
                throw new \Symfony\Component\HttpFoundation\Exception\BadRequestException($this->getTranslator()->trans('opportunity.stage.invalid', [], 'validators'), $e->getCode(), $e);
            }
        }

        $opportunity = $this->edit($opportunity, $data);

        $company = $this->resolveCompanyOrThrow($request, $em);
        $opportunity->setCompany($company);

        if (isset($data['contactId'])) {
            $customer = $em->getRepository(Contact::class)->find($data['contactId']);

            if (!$customer) {
                return $this->json(data: ['error' => $this->getTranslator()->trans('http_error.not_found', ['%id%' => $request['contactId']], 'errors')], status: 404);
            }

            $opportunity->setContact($customer);
        }

        if (isset($data['companyId'])) {
            $company = $em->getRepository(Company::class)->find($data['companyId']);

            if (!$company) {
                return $this->json(data: ['error' => $this->getTranslator()->trans('http_error.not_found', ['%id%' => $request['companyId']], 'errors')], status: 404);
            }

            $opportunity->setCompany($company);
        }

        if (isset($data['customerId'])) {
            $customer = $em->getRepository(Customer::class)->find($data['customerId']);

            if (!$customer) {
                return $this->json(data: ['error' => $this->getTranslator()->trans('http_error.not_found', ['%id%' => $request['customerId']], 'errors')], status: 404);
            }

            $opportunity->setCustomer($customer);
        }

        if (isset($data['assignedToId'])) {
            $assignedTo = $em->getRepository(User::class)->find($data['assignedToId']);
            if (!$assignedTo) {
                return $this->json(data: ['error' => $this->getTranslator()->trans('http_error.not_found', ['%id%' => $request['assignedToId']], 'errors')], status: 404);
            }

            $opportunity->setAssignedTo($assignedTo);
        }

        return $opportunity;
    }

    /**
     * Get pipeline summary with forecasted values.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/pipeline/summary', name: 'pipeline_summary', methods: ['GET'])]
    public function getPipelineSummary(Request $request, EntityManagerInterface $em, OpportunityService $opportunityService): Response
    {
        // Get opportunities using repository directly to avoid JsonResponse wrapping
        $user = $this->getUserOrThrow();

        $company = null;
        try {
            $company = $this->resolveCompanyOrThrow($request, $em);
        } catch (\Throwable $e) {
            if (!$user->isAdmin()) {
                throw $e;
            }
        }

        if ($user->isAdmin() && !$company) {
            $criteria = [];
        } elseif ($user->isAdmin() && $company) {
            $criteria = ['company' => $company];
        } else {
            if (!$company) {
                throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.company_required', [], 'errors'));
            }

            if (!$user->isAuthorizedForCompany($company)) {
                throw $this->createAccessDeniedException($this->getTranslator()->trans('http_error.access_denied_company', [], 'errors'));
            }

            $criteria = ['company' => $company];
        }

        $repository = $em->getRepository(Opportunity::class);
        $opportunities = $repository->findBy($criteria, ['stage' => 'ASC']);

        $totalEstimated = $opportunityService->calculateTotalPipelineValue($opportunities);
        $totalForecasted = $opportunityService->calculateTotalForecastedValue($opportunities);
        $byStage = $opportunityService->getOpportunitiesByStage($opportunities);

        $stageSummary = [];
        foreach ($byStage as $stage => $stageOpportunities) {
            $stageTotal = 0.0;
            $stageForecasted = 0.0;
            foreach ($stageOpportunities as $opp) {
                $stageTotal += $opp->getEstimatedValue() ?: 0.0;
                $stageForecasted += $opportunityService->calculateForecastedValue($opp);
            }
            $stageSummary[$stage] = [
                'estimated_value' => $stageTotal,
                'forecasted_value' => $stageForecasted,
                'count' => count($stageOpportunities),
            ];
        }

        // Décomptes par statut : une bande de chiffres clés répond d'abord à
        // « combien d'opportunités sont ouvertes ». by_stage groupe par étape du
        // pipeline, qui est un autre axe — une opportunité en négociation est
        // ouverte, une opportunité en étape « won » aussi tant que son statut
        // n'a pas suivi.
        $counts = ['total' => count($opportunities), 'open' => 0, 'won' => 0, 'lost' => 0];

        foreach ($opportunities as $opportunity) {
            $status = $opportunity->getStatus()?->value;

            if (null !== $status && isset($counts[$status])) {
                ++$counts[$status];
            }
        }

        return $this->json([
            'count' => $counts,
            'total_estimated_value' => $totalEstimated,
            'total_forecasted_value' => $totalForecasted,
            'by_stage' => $stageSummary,
        ]);
    }

    /**
     * Update opportunity stage (and automatically update probability).
     *
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[IsGranted('IS_AUTHENTICATED_FULLY')]
    #[Route(path: '/{id}/stage', name: 'update_stage', methods: ['PUT', 'PATCH'])]
    public function updateStage(Request $request, EntityManagerInterface $em, OpportunityService $opportunityService): Response
    {
        $this->denyAccessUnlessGranted('edit_opportunities', 'crm');
        $data = json_decode($request->getContent(), true);
        $stageValue = $data['stage'] ?? null;

        if (!$stageValue) {
            return $this->json([
                'title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'),
                'violations' => [
                    'stage' => ['Stage is required'],
                ],
            ], status: 400);
        }

        try {
            $stage = OpportunityStage::from($stageValue);
        } catch (\ValueError $e) {
            return $this->json([
                'title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'),
                'violations' => [
                    'stage' => ['Invalid stage value'],
                ],
            ], status: 400);
        }

        // Fetch the opportunity and check company access
        $opportunity = $this->getEntityOr404AndCheckCompany($em, Opportunity::class, $request->attributes->get('id'), $request);

        // Update stage and probability
        $opportunity->setStage($stage);
        $opportunityService->updateProbabilityByStage($opportunity);

        $em->flush();

        return $this->json($opportunity, context: ['groups' => ['summary', 'details']]);
    }
}
