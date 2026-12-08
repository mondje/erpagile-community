<?php

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Modules\CRM\Domain\Entity\Contact;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Routing\RouteRequirements;
use App\Shared\Enum\CustomerType;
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
    path: '/api/contacts',
    name: 'app_contacts_',
    requirements: ['id' => RouteRequirements::UUID]
)]
class ContactController extends AbstractController
{
    /**
     * @throws \Throwable
     */
    /**
     * Contacts de la société, avec les filtres de l'écran : recherche `q`
     * (nom, email, téléphone, poste, client), `position` et `email` (contient),
     * `customerId`, `createdFrom` / `createdTo`, tri `sort` + `direction`.
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('view_contacts', 'crm');
        ['page' => $page, 'limit' => $limit, 'offset' => $offset] = $this->getPaginationParams($request);
        if ($request->query->getBoolean('export')) {
            // Export tableur : toute la sélection filtrée, pas une page.
            [$page, $limit, $offset] = [1, 5000, 0];
        }

        $qb = $em->createQueryBuilder()->select('c', 'cu')->from(Contact::class, 'c')->leftJoin('c.customer', 'cu');
        $company = null;
        try {
            $company = $this->resolveCompanyOrThrow($request, $em);
        } catch (\Throwable $e) {
            // Un administrateur sans société active voit tous les contacts.
            if (!$this->getUserOrThrow()->isAdmin()) {
                throw $e;
            }
        }
        if ($company) {
            $qb->andWhere('c.company = :company')->setParameter('company', $company);
        }

        $like = static fn (string $value): string => '%'.mb_strtolower(addcslashes(trim($value), '%_')).'%';
        if ('' !== trim($q = (string) $request->query->get('q'))) {
            $qb->andWhere("LOWER(CONCAT(c.firstName, ' ', c.lastName)) LIKE :q OR LOWER(c.email) LIKE :q OR LOWER(COALESCE(c.phone, '')) LIKE :q OR LOWER(COALESCE(c.position, '')) LIKE :q OR LOWER(cu.name) LIKE :q")
                ->setParameter('q', $like($q));
        }
        foreach (['position' => 'c.position', 'email' => 'c.email'] as $param => $field) {
            if ('' !== trim($value = (string) $request->query->get($param))) {
                $qb->andWhere("LOWER({$field}) LIKE :{$param}")->setParameter($param, $like($value));
            }
        }
        if (\Symfony\Component\Uid\Uuid::isValid($customer = (string) $request->query->get('customerId'))) {
            $qb->andWhere('cu.id = :customer')->setParameter('customer', $customer);
        }
        foreach (['createdFrom' => '>=', 'createdTo' => '<'] as $param => $operator) {
            $date = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $request->query->get($param));
            if ($date) {
                $qb->andWhere("c.createdAt {$operator} :{$param}")->setParameter($param, 'createdTo' === $param ? $date->modify('+1 day') : $date);
            }
        }

        $sortable = ['createdAt' => 'c.createdAt', 'fullName' => 'c.lastName', 'lastName' => 'c.lastName', 'email' => 'c.email', 'customer.name' => 'cu.name'];
        $sort = $sortable[(string) $request->query->get('sort')] ?? 'c.createdAt';
        $direction = 'asc' === strtolower((string) $request->query->get('direction')) ? 'ASC' : 'DESC';
        $qb->orderBy($sort, $direction)->addOrderBy('c.lastName', 'ASC');

        $total = (int) (clone $qb)->select('COUNT(c.id)')->resetDQLPart('orderBy')->getQuery()->getSingleScalarResult();
        $items = $qb->setFirstResult($offset)->setMaxResults($limit)->getQuery()->getResult();

        // Groupe summary : la liste n'expose ni l'auteur ni ses sociétés.
        return $this->jsonPaginated($items, $total, $page, $limit, ['groups' => ['summary']]);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_contacts', 'crm');
        $data = json_decode($request->getContent(), true);
        $contact = $this->editContact(new Contact(), $request, $data, $em);

        if (null !== ($response = $this->validate($contact, null, groups: ['Create']))) {
            return $response;
        }

        $em->persist($contact);
        $em->flush();

        return $this->json($contact, status: 201, context: ['groups' => 'summary']);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $contact = $this->getEntityOr404AndCheckCompany($em, Contact::class, $request->attributes->get('id'), $request);

        return $this->json($contact, context: ['groups' => ['summary', 'details']]);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    public function update(Request $request, Contact $contact, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('update_contacts', 'crm');
        // Fetch the entity and check if it belongs to the company of the request
        $contact = $this->getEntityOr404AndCheckCompany($em, Contact::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true);
        $contact = $this->editContact($contact, $request, $data, $em);

        if (null !== ($response = $this->validate($contact, null, groups: ['Update']))) {
            return $response;
        }

        $em->flush();

        return $this->json($contact);
    }

    /**
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, Contact $contact, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_contacts', 'crm');
        // Fetch the entity and check if it belongs to the company of the request
        $contact = $this->getEntityOr404AndCheckCompany($em, Contact::class, $request->attributes->get('id'), $request);

        try {
            $em->remove($contact);
            $em->flush();
        } catch (\Throwable $e) {
            $this->logErr($e, ['contact_id' => $contact->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $contact->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    /**
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     */
    public function editContact(Contact $contact, Request $request, array $data, EntityManagerInterface $em): object
    {
        if (isset($data['customerId'])) {
            $customer = $em->getRepository(Customer::class)->find($data['customerId']);

            if (!$customer) {
                return $this->json(['error' => $this->getTranslator()->trans('http_error.not_found', ['%id%' => $data['customerId']], 'errors')], 404);
            }

            $contact->setCustomer($customer);
        }

        $contact = $this->edit($contact, $data);

        $company = $this->resolveCompanyOrThrow($request, $em);
        $contact->setCompany($company);

        return $contact;
    }

    #[Route(path: '/{id}/convert-to-customer', name: 'convert', methods: ['POST'])]
    public function convertToCustomer(Contact $contact, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_customers', 'crm');
        $customer = new Customer();
        $customer->setName($contact->getFirstName().' '.$contact->getLastName());
        $customer->setType(CustomerType::INDIVIDUAL);
        $customer->setEmail($contact->getEmail());
        $customer->setPhone($contact->getPhone());
        $customer->setCompany($contact->getCompany());

        $em->persist($customer);
        $em->flush();

        return $this->json($customer, context: ['groups' => 'details']);
    }
}
