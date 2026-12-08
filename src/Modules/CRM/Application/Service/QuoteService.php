<?php

declare(strict_types=1);

namespace App\Modules\CRM\Application\Service;

use App\Entity\Company;
use App\Modules\CRM\Domain\Entity\Contact;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\Product;
use App\Modules\CRM\Domain\Entity\Quote;
use App\Modules\CRM\Domain\Entity\QuoteItem;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service for managing quotes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class QuoteService
{
    private EntityManagerInterface $em;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
    }

    // Quote methods
    public function getAllQuotes(): array
    {
        return $this->em->getRepository(Quote::class)->findAll();
    }

    public function getQuoteById(string $id): ?Quote
    {
        return $this->em->getRepository(Quote::class)->find($id);
    }

    /**
     * Numéro de devis suivant, au format DEV-{année}-{séquence}.
     *
     * Un numéro de devis est une séquence, pas une saisie : le laisser à la
     * charge de l'appelant rendait la création impossible depuis le formulaire.
     */
    public function nextQuoteNumber(): string
    {
        $year = (new \DateTimeImmutable())->format('Y');
        $prefix = sprintf('DEV-%s-', $year);

        $last = $this->em->createQueryBuilder()
            ->select('q.quoteNumber')
            ->from(Quote::class, 'q')
            ->where('q.quoteNumber LIKE :prefix')
            ->setParameter('prefix', $prefix.'%')
            ->orderBy('q.quoteNumber', 'DESC')
            ->setMaxResults(1)
            ->getQuery()
            ->getOneOrNullResult();

        $next = 1;
        if ($last && preg_match('/(\d+)$/', (string) $last['quoteNumber'], $m)) {
            $next = ((int) $m[1]) + 1;
        }

        return $prefix.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
    }

    /**
     * $company est requis : sans société, l'enregistrement est orphelin et le
     * contrôle d'accès multi-société le rend invisible à tout le monde (403).
     */
    public function createQuote(
        string $quoteNumber,
        Contact $contact,
        Company $company,
        ?string $subject = null,
        ?string $description = null,
        ?\DateTimeImmutable $issueDate = null,
        ?\DateTimeImmutable $expiryDate = null,
        string $currency = 'USD',
        ?Customer $customer = null,
    ): Quote {
        $quote = new Quote();
        $quote->setQuoteNumber($quoteNumber);
        $quote->setSubject($subject);
        $quote->setDescription($description);
        $quote->setIssueDate($issueDate);
        $quote->setExpiryDate($expiryDate);
        $quote->setCurrency($currency);
        $quote->setContact($contact);
        $quote->setCustomer($customer);
        $quote->setCompany($company);

        $this->em->persist($quote);
        $this->em->flush();

        return $quote;
    }

    public function updateQuote(
        Quote $quote,
        ?string $quoteNumber = null,
        ?string $subject = null,
        ?string $description = null,
        ?\DateTimeImmutable $issueDate = null,
        ?\DateTimeImmutable $expiryDate = null,
        ?string $currency = null,
        ?Contact $contact = null,
        ?Customer $customer = null,
    ): Quote {
        if (null !== $quoteNumber) {
            $quote->setQuoteNumber($quoteNumber);
        }
        if (null !== $subject) {
            $quote->setSubject($subject);
        }
        if (null !== $description) {
            $quote->setDescription($description);
        }
        if (null !== $issueDate) {
            $quote->setIssueDate($issueDate);
        }
        if (null !== $expiryDate) {
            $quote->setExpiryDate($expiryDate);
        }
        if (null !== $currency) {
            $quote->setCurrency($currency);
        }
        if (null !== $contact) {
            $quote->setContact($contact);
        }
        if (null !== $customer) {
            $quote->setCustomer($customer);
        }

        $this->em->flush();

        return $quote;
    }

    public function deleteQuote(Quote $quote): void
    {
        $this->em->remove($quote);
        $this->em->flush();
    }

    // QuoteItem methods
    public function addQuoteItem(
        Quote $quote,
        string $description,
        int $quantity,
        float $unitPrice,
        float $discount = 0.0,
        ?Product $product = null,
    ): QuoteItem {
        $item = new QuoteItem();
        $item->setDescription($description);
        $item->setQuantity($quantity);
        $item->setUnitPrice($unitPrice);
        $item->setDiscount($discount);
        $item->setProduct($product);
        $item->setCurrency($quote->getCurrency());
        $item->setQuote($quote);

        $this->em->persist($item);
        $this->em->flush();

        // Recalculate quote totals
        $quote->recalculateTotals();
        $this->em->flush();

        return $item;
    }

    public function updateQuoteItem(
        QuoteItem $item,
        ?string $description = null,
        ?int $quantity = null,
        ?float $unitPrice = null,
        ?float $discount = null,
        ?Product $product = null,
    ): QuoteItem {
        if (null !== $description) {
            $item->setDescription($description);
        }
        if (null !== $quantity) {
            $item->setQuantity($quantity);
        }
        if (null !== $unitPrice) {
            $item->setUnitPrice($unitPrice);
        }
        if (null !== $discount) {
            $item->setDiscount($discount);
        }
        if (null !== $product) {
            $item->setProduct($product);
        }

        $this->em->flush();

        // Recalculate quote totals
        $quote = $item->getQuote();
        if ($quote) {
            $quote->recalculateTotals();
            $this->em->flush();
        }

        return $item;
    }

    public function deleteQuoteItem(QuoteItem $item): void
    {
        $quote = $item->getQuote();
        if ($quote) {
            $this->em->remove($item);
            $this->em->flush();

            // Recalculate quote totals
            $quote->recalculateTotals();
            $this->em->flush();
        }
    }

    // Status management
    public function sendQuote(Quote $quote): Quote
    {
        $quote->setStatus('sent');
        $this->em->flush();

        return $quote;
    }

    public function acceptQuote(Quote $quote): Quote
    {
        $quote->setStatus('accepted');
        $this->em->flush();

        return $quote;
    }

    public function rejectQuote(Quote $quote): Quote
    {
        $quote->setStatus('rejected');
        $this->em->flush();

        return $quote;
    }

    public function expireQuote(Quote $quote): Quote
    {
        $quote->setStatus('expired');
        $this->em->flush();

        return $quote;
    }

    public function draftQuote(Quote $quote): Quote
    {
        $quote->setStatus('draft');
        $this->em->flush();

        return $quote;
    }
}
