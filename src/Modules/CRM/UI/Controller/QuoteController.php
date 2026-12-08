<?php

declare(strict_types=1);

namespace App\Modules\CRM\UI\Controller;

use App\Controller\AbstractController;
use App\Core\Document\PdfRenderer;
use App\Modules\CRM\Application\Service\QuoteService;
use App\Modules\CRM\Domain\Entity\Contact;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\CRM\Domain\Entity\Quote;
use App\Modules\CRM\Domain\Entity\QuoteItem;
use App\Modules\CRM\Infrastructure\Document\SalesDocument;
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
    path: '/api/quotes',
    name: 'app_quotes_',
    requirements: ['id' => '^[0-9a-fA-F]{8}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{4}\-[0-9a-fA-F]{12}$']
)]
class QuoteController extends AbstractController
{
    private QuoteService $quoteService;

    public function __construct(QuoteService $quoteService)
    {
        $this->quoteService = $quoteService;
    }

    // Quote endpoints
    /**
     * List quotes with optional filtering.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(name: 'list', methods: ['GET'])]
    public function list(Request $request, EntityManagerInterface $em): Response
    {
        $company = $this->resolveCompanyOrThrow($request, $em);
        $quotes = $this->quoteService->getAllQuotes();

        // Filter by company
        $companyQuotes = [];
        foreach ($quotes as $quote) {
            if ($quote->getCompany()?->getId() === $company->getId()) {
                $companyQuotes[] = $quote;
            }
        }

        return $this->json($companyQuotes, context: ['groups' => 'summary']);
    }

    /**
     * Create a new quote.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/create', name: 'create', methods: ['POST'])]
    public function create(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('create_quotes', 'crm');
        $data = json_decode($request->getContent(), true) ?: [];

        $quoteNumber = $data['quoteNumber'] ?? null;
        $subject = $data['subject'] ?? null;
        $description = $data['description'] ?? null;
        $issueDate = isset($data['issueDate']) ? new \DateTimeImmutable($data['issueDate']) : null;
        $expiryDate = isset($data['expiryDate']) ? new \DateTimeImmutable($data['expiryDate']) : null;
        $company = $this->resolveCompanyOrThrow($request, $em);
        $currency = $data['currency'] ?? \App\Core\Localization\Localization::currency($company);
        $contactId = $data['contactId'] ?? null;
        $customerId = $data['customerId'] ?? null;

        if (!$contactId) {
            return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => ['contactId' => [$this->getTranslator()->trans('resource.field.required', [], 'validators')]]], 400);
        }
        if (null !== ($invalid = $this->invalidTaxRate($data))) {
            return $invalid;
        }

        $contact = $this->referencedEntityOrThrow($em, Contact::class, $contactId, $request);
        $customer = $customerId ? $this->referencedEntityOrThrow($em, Customer::class, $customerId, $request) : null;

        // Arguments nommés : la signature du service attend (quoteNumber, contact,
        // subject, …) et l'appel positionnel passait $subject en place du contact.
        // Le numéro est généré quand il n'est pas fourni.
        $quote = $this->quoteService->createQuote(
            quoteNumber: $quoteNumber ?: $this->quoteService->nextQuoteNumber(),
            contact: $contact,
            company: $company,
            subject: $subject,
            description: $description,
            issueDate: $issueDate,
            expiryDate: $expiryDate,
            currency: $currency,
            customer: $customer
        );
        $this->applyTaxRate($quote, $data, $em);

        return $this->json($quote, 201, context: ['groups' => 'summary']);
    }

    /**
     * Read a quote.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'read', methods: ['GET'])]
    public function read(Request $request, EntityManagerInterface $em): Response
    {
        $quote = $this->getEntityOr404AndCheckCompany($em, Quote::class, $request->attributes->get('id'), $request);

        return $this->json($quote, context: ['groups' => 'details']);
    }

    /**
     * Update a quote.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'update', methods: ['PUT', 'PATCH', 'POST'])]
    public function update(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('update_quotes', 'crm');
        $quote = $this->getEntityOr404AndCheckCompany($em, Quote::class, $request->attributes->get('id'), $request);

        $data = json_decode($request->getContent(), true) ?: [];

        $quoteNumber = $data['quoteNumber'] ?? null;
        $subject = $data['subject'] ?? null;
        $description = $data['description'] ?? null;
        $issueDate = isset($data['issueDate']) ? new \DateTimeImmutable($data['issueDate']) : null;
        $expiryDate = isset($data['expiryDate']) ? new \DateTimeImmutable($data['expiryDate']) : null;
        $currency = $data['currency'] ?? null;
        $contactId = $data['contactId'] ?? null;
        $customerId = $data['customerId'] ?? null;

        if (null !== ($invalid = $this->invalidTaxRate($data))) {
            return $invalid;
        }
        $contact = $contactId ? $this->referencedEntityOrThrow($em, Contact::class, $contactId, $request) : null;
        $customer = $customerId ? $this->referencedEntityOrThrow($em, Customer::class, $customerId, $request) : null;

        $quote = $this->quoteService->updateQuote(
            $quote,
            $quoteNumber,
            $subject,
            $description,
            $issueDate,
            $expiryDate,
            $currency,
            $contact,
            $customer
        );
        $this->applyTaxRate($quote, $data, $em);

        return $this->json($quote);
    }

    /** @param array<string, mixed> $data */
    private function invalidTaxRate(array $data): ?Response
    {
        $rate = $data['taxRate'] ?? null;
        if (null === $rate || (is_numeric($rate) && $rate >= 0 && $rate <= 100)) {
            return null;
        }

        return $this->json(['title' => $this->getTranslator()->trans('http_error.bad_request', [], 'errors'), 'violations' => ['taxRate' => [
            $this->getTranslator()->trans('resource.field.between', ['{{ min }}' => 0, '{{ max }}' => 100], 'validators'),
        ]]], 400);
    }

    /**
     * Taux de taxe saisi dans le formulaire : il n'était pas transmis au
     * service et restait à 0 quelle que soit la saisie.
     *
     * @param array<string, mixed> $data
     */
    private function applyTaxRate(Quote $quote, array $data, EntityManagerInterface $em): void
    {
        if (!array_key_exists('taxRate', $data)) {
            return;
        }
        $quote->setTaxRate(is_numeric($data['taxRate']) ? (float) $data['taxRate'] : 0.0);
        $quote->recalculateTotals();
        $em->flush();
    }

    /**
     * Delete a quote.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/{id}', name: 'delete', methods: ['DELETE'])]
    public function delete(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('delete_quotes', 'crm');
        $quote = $this->getEntityOr404AndCheckCompany($em, Quote::class, $request->attributes->get('id'), $request);

        try {
            $this->quoteService->deleteQuote($quote);
        } catch (\Throwable $e) {
            $this->logErr($e, ['quote_id' => $quote->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $quote->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    // QuoteItem endpoints
    /**
     * Add item to quote.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \Throwable
     */
    #[Route(path: '/{quoteId}/items', name: 'add_item', methods: ['POST'])]
    public function addItem(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_quotes', 'crm');
        $quote = $this->getEntityOr404AndCheckCompany($em, Quote::class, $request->attributes->get('quoteId'), $request);

        $data = json_decode($request->getContent(), true) ?: [];

        $description = $data['description'] ?? null;
        $quantity = $data['quantity'] ?? null;
        $unitPrice = $data['unitPrice'] ?? null;
        $discount = $data['discount'] ?? 0.0;
        $productId = $data['productId'] ?? null;

        if (!$description || null === $quantity || null === $unitPrice) {
            return $this->json(['error' => 'Description, quantity, and unit price are required'], 400);
        }

        $product = $productId ? $this->referencedEntityOrThrow($em, Product::class, $productId, $request) : null;

        $item = $this->quoteService->addQuoteItem(
            $quote,
            $description,
            (int) $quantity,
            (float) $unitPrice,
            (float) $discount,
            $product
        );

        return $this->json($item, 201, context: ['groups' => 'summary']);
    }

    /**
     * Update quote item.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/items/{itemId}', name: 'update_item', methods: ['PUT', 'PATCH', 'POST'])]
    public function updateItem(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_quotes', 'crm');
        $item = $em->getRepository(QuoteItem::class)->find($request->attributes->get('itemId'));
        if (!$item) {
            throw $this->createNotFoundException('Quote item not found');
        }

        // Check company access through the quote
        $this->getEntityOr404AndCheckCompany($em, Quote::class, $item->getQuote()->getId(), $request);

        $data = json_decode($request->getContent(), true) ?: [];

        $description = $data['description'] ?? null;
        $quantity = isset($data['quantity']) ? (int) $data['quantity'] : null;
        $unitPrice = isset($data['unitPrice']) ? (float) $data['unitPrice'] : null;
        $discount = isset($data['discount']) ? (float) $data['discount'] : null;
        $productId = $data['productId'] ?? null;

        $product = $productId ? $this->referencedEntityOrThrow($em, Product::class, $productId, $request) : null;

        $item = $this->quoteService->updateQuoteItem(
            $item,
            $description,
            $quantity,
            $unitPrice,
            $discount,
            $product
        );

        return $this->json($item, context: ['groups' => 'summary']);
    }

    /**
     * Delete quote item.
     *
     * @throws ContainerExceptionInterface
     * @throws NotFoundExceptionInterface
     * @throws \ReflectionException
     */
    #[Route(path: '/items/{itemId}', name: 'delete_item', methods: ['DELETE'])]
    public function deleteItem(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_quotes', 'crm');
        $item = $em->getRepository(QuoteItem::class)->find($request->attributes->get('itemId'));
        if (!$item) {
            throw $this->createNotFoundException('Quote item not found');
        }

        // Check company access through the quote
        $this->getEntityOr404AndCheckCompany($em, Quote::class, $item->getQuote()->getId(), $request);

        try {
            $this->quoteService->deleteQuoteItem($item);
        } catch (\Throwable $e) {
            $this->logErr($e, ['quote_item_id' => $item->getId()]);
            throw new ConflictHttpException($this->getTranslator()->trans('http_error.request_cannot_be_processed', ['%id%' => $item->getId()], 'errors'), $e);
        }

        return new JsonResponse(null, 204);
    }

    // Quote status endpoints
    #[Route(path: '/{id}/send', name: 'send', methods: ['POST'])]
    public function send(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_quotes', 'crm');
        $quote = $this->getEntityOr404AndCheckCompany($em, Quote::class, $request->attributes->get('id'), $request);
        $quote = $this->quoteService->sendQuote($quote);

        return $this->json($quote);
    }

    #[Route(path: '/{id}/accept', name: 'accept', methods: ['POST'])]
    public function accept(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_quotes', 'crm');
        $quote = $this->getEntityOr404AndCheckCompany($em, Quote::class, $request->attributes->get('id'), $request);
        $quote = $this->quoteService->acceptQuote($quote);

        return $this->json($quote);
    }

    #[Route(path: '/{id}/reject', name: 'reject', methods: ['POST'])]
    public function reject(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_quotes', 'crm');
        $quote = $this->getEntityOr404AndCheckCompany($em, Quote::class, $request->attributes->get('id'), $request);
        $quote = $this->quoteService->rejectQuote($quote);

        return $this->json($quote);
    }

    #[Route(path: '/{id}/expire', name: 'expire', methods: ['POST'])]
    public function expire(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_quotes', 'crm');
        $quote = $this->getEntityOr404AndCheckCompany($em, Quote::class, $request->attributes->get('id'), $request);
        $quote = $this->quoteService->expireQuote($quote);

        return $this->json($quote);
    }

    #[Route(path: '/{id}/draft', name: 'draft', methods: ['POST'])]
    public function draft(Request $request, EntityManagerInterface $em): Response
    {
        $this->denyAccessUnlessGranted('edit_quotes', 'crm');
        $quote = $this->getEntityOr404AndCheckCompany($em, Quote::class, $request->attributes->get('id'), $request);
        $quote = $this->quoteService->draftQuote($quote);

        return $this->json($quote);
    }

    /** PDF du devis à envoyer au client. */
    #[Route(path: '/{id}/pdf', name: 'pdf', methods: ['GET'])]
    public function pdf(Request $request, EntityManagerInterface $em, PdfRenderer $renderer): Response
    {
        $this->denyAccessUnlessGranted('view_quotes', 'crm');
        /** @var Quote $quote */
        $quote = $this->getEntityOr404AndCheckCompany($em, Quote::class, $request->attributes->get('id'), $request);

        return $renderer->response(SalesDocument::fromQuote($quote), $quote->getCompany());
    }
}
