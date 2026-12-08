<?php

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\CRM\Application\Service\CustomerService;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Shared\Enum\CustomerType;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\Routing\Annotation\Route;

// <--- Import your Enum class

/**
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
#[Route(
    path: '/api/customers',
    name: 'app_customers_',
    requirements: ['id' => '^[0-9a-fA-F]{8}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{12}$']
)]
class CustomerController extends AbstractController
{
    private CustomerService $customerService;

    public function __construct(CustomerService $customerService)
    {
        $this->customerService = $customerService;
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $company = $this->resolveCompanyOrThrow($request, $em);

        return $this->listEntitiesByCompany(
            request: $request,
            em: $em,
            entityClass: Customer::class,
            extraCriteria: ['company' => $company], // Filter by company here
        );
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    // #[IsGranted('IS_AUTHENTICATED_FULLY')]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $data = json_decode($request->getContent(), true) ?? [];

        $customer = new Customer();

        $customer = $this->editCustomer($customer, $data, $request, $em);

        if (null !== ($response = $this->validate($customer, null, ['Create']))) {
            return $response;
        }

        $em->persist($customer);
        $em->flush();

        return $this->json($customer, 201, context: ['groups' => 'summary']);
    }

    /**
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        // Fetch the entity and check if it belongs to the company of the request
        $customer = $this->getEntityOr404AndCheckCompany($em, Customer::class, $request->attributes->get('id'), $request);

        return $this->json($customer, context: ['groups' => 'details']);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     * @throws ContainerExceptionInterface
     */
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    // #[IsGranted('IS_AUTHENTICATED_FULLY')] // You might want to add this
    public function update(Request $request, EntityManagerInterface $em): Response // Removed Customer $customer param for consistency with getEntityOr404AndCheckCompany
    {
        // Fetch the entity and check if it belongs to the company of the request
        $customer = $this->getEntityOr404AndCheckCompany($em, Customer::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?? [];
        // Use the new dedicated editCustomer method
        $customer = $this->editCustomer($customer, $data, $request, $em);

        if (null !== ($response = $this->validate($customer, null, ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($customer);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    // #[IsGranted('IS_AUTHENTICATED_FULLY')] // You might want to add this
    public function delete(Request $request, EntityManagerInterface $em): Response // Removed Customer $customer param for consistency
    {
        // Fetch the entity and check if it belongs to the company of the request
        $customer = $this->getEntityOr404AndCheckCompany($em, Customer::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($customer);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, ['customer_id' => $customer->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $customer->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    /**
     * Helper method to edit a Customer entity, handling specific type conversions like Enums.
     */
    protected function editCustomer(Customer $customer, array $data, Request $request, EntityManagerInterface $em): object
    {
        // Handle CustomerType enum conversion
        if (isset($data['type'])) {
            try {
                $data['type'] = CustomerType::from($data['type']); // Convert string to Enum case
            } catch (\ValueError $e) {
                // If the string value doesn't exist in the enum, throw a BadRequest error
                throw new \Symfony\Component\HttpFoundation\Exception\BadRequestException($this->getTranslator()->trans('customer.type.invalid', [], 'validators'), $e->getCode(), $e);
            }
        }

        $customer = $this->edit($customer, $data);

        $company = $this->resolveCompanyOrThrow($request, $em);
        $customer->setCompany($company);

        return $customer;
    }

    /**
     * Get 360° view of a customer including interactions, opportunities, leads, and stats.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/{id}/360', name: 'view_360', methods: ['GET'])]
    public function view360(Request $request, EntityManagerInterface $em): Response
    {
        // Fetch the entity and check if it belongs to the company of the request
        $customer = $this->getEntityOr404AndCheckCompany($em, Customer::class, $request->attributes->get('id'), $request);

        $view360Data = $this->customerService->getCustomer360View($customer);

        return $this->json($view360Data, context: ['groups' => 'details']);
    }

    /**
     * Get interactions for a customer.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/{id}/interactions', name: 'customer_interactions', methods: ['GET'])]
    public function getInteractions(Request $request, EntityManagerInterface $em): Response
    {
        // Fetch the entity and check if it belongs to the company of the request
        $customer = $this->getEntityOr404AndCheckCompany($em, Customer::class, $request->attributes->get('id'), $request);

        $interactions = $this->customerService->getCustomerInteractions($customer);

        return $this->json($interactions, context: ['groups' => 'summary']);
    }

    /**
     * Get upcoming interactions for a customer (next 7 days).
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/{id}/interactions/upcoming', name: 'customer_upcoming_interactions', methods: ['GET'])]
    public function getUpcomingInteractions(Request $request, EntityManagerInterface $em): Response
    {
        // Fetch the entity and check if it belongs to the company of the request
        $customer = $this->getEntityOr404AndCheckCompany($em, Customer::class, $request->attributes->get('id'), $request);

        $interactions = $this->customerService->getUpcomingInteractions($customer);

        return $this->json($interactions, context: ['groups' => 'summary']);
    }
}
