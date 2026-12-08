<?php

declare(strict_types=1);

namespace App\Modules\CRM\Application\Portal;

use App\Core\Document\PdfRenderer;
use App\Core\Notification\Notifier;
use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\PortalAccess;
use App\Modules\CRM\Domain\Entity\Quote;
use App\Modules\CRM\Infrastructure\Document\SalesDocument;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Devis envoyés au client : PDF, acceptation ou refus en ligne tant que le
 * devis est valable. Les brouillons restent internes.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
final class QuotesSection extends AbstractPortalSection
{
    private const VISIBLE = ['sent', 'accepted', 'rejected', 'expired'];
    private const TONES = ['sent' => 'info', 'accepted' => 'success', 'rejected' => 'danger', 'expired' => 'neutral'];

    public function __construct(EntityManagerInterface $em, TranslatorInterface $translator, private readonly PdfRenderer $renderer, private readonly Notifier $notifier)
    {
        parent::__construct($em, $translator);
    }

    public function code(): string
    {
        return 'quotes';
    }

    public function module(): string
    {
        return 'crm';
    }

    public function position(): int
    {
        return 10;
    }

    public function count(Customer $customer): int
    {
        return (int) $this->query($customer)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();
    }

    public function pending(Customer $customer): int
    {
        return (int) $this->query($customer)->select('COUNT(e.id)')->andWhere("e.status = 'sent'")
            ->andWhere('e.expiryDate IS NULL OR e.expiryDate >= :today')->setParameter('today', new \DateTime('today'))
            ->getQuery()->getSingleScalarResult();
    }

    public function list(Customer $customer, int $page, int $limit, string $locale): array
    {
        $page = $this->paginate($this->query($customer)->orderBy('e.issueDate', 'DESC')->addOrderBy('e.createdAt', 'DESC'), $page, $limit);

        return ['total' => $page['total'], 'items' => array_map(fn (Quote $q) => [
            'id' => (string) $q->getId(),
            'number' => $q->getQuoteNumber(),
            'title' => $q->getSubject(),
            'date' => self::date($q->getIssueDate()),
            'dueDate' => self::date($q->getExpiryDate()),
            'dueLabel' => $this->label('field.valid_until', $locale),
            'amount' => self::money($q->getTotal(), $q->getCurrency()),
            'currency' => $q->getCurrency(),
            'status' => $q->getStatus(),
            'statusLabel' => $this->enum('quote_status', $q->getStatus(), $locale),
            'tone' => self::TONES[$q->getStatus()] ?? 'neutral',
            'pdf' => true,
            'actions' => $this->open($q) ? [
                ['code' => 'accept', 'label' => $this->label('action.accept_quote', $locale), 'confirm' => $this->label('action.accept_quote_confirm', $locale), 'variant' => 'primary'],
                ['code' => 'reject', 'label' => $this->label('action.reject_quote', $locale), 'confirm' => $this->label('action.reject_quote_confirm', $locale)],
            ] : [],
        ], $page['items'])];
    }

    public function pdf(Customer $customer, string $id, string $locale): ?Response
    {
        $quote = $this->own(Quote::class, $id, $customer);
        if (!$quote instanceof Quote || !in_array($quote->getStatus(), self::VISIBLE, true)) {
            return null;
        }

        return $this->renderer->response(SalesDocument::fromQuote($quote), $quote->getCompany());
    }

    public function act(Customer $customer, PortalAccess $access, string $id, string $action, array $data): ?string
    {
        $quote = $this->own(Quote::class, $id, $customer);
        if (!$quote instanceof Quote || !in_array($quote->getStatus(), self::VISIBLE, true)) {
            return 'portal.not_found';
        }
        if (!in_array($action, ['accept', 'reject'], true)) {
            return 'portal.action_unknown';
        }
        if (!$this->open($quote)) {
            return 'portal.quote_closed';
        }
        $quote->setStatus('accept' === $action ? 'accepted' : 'rejected');
        $this->em->flush();
        // Le commercial qui a créé le devis (sinon les administrateurs) est prévenu.
        $this->notifier->notify($this->notifier->ownerOrAdmins($quote->getCreatedBy(), $quote->getCompany()), 'portal', 'accept' === $action ? 'portal.quote_accepted' : 'portal.quote_rejected',
            ['%customer%' => $customer->getName(), '%number%' => $quote->getQuoteNumber()], '/crm/quotes/'.$quote->getId(), company: $quote->getCompany());

        return null;
    }

    private function open(Quote $quote): bool
    {
        return 'sent' === $quote->getStatus() && (null === $quote->getExpiryDate() || $quote->getExpiryDate()->format('Y-m-d') >= date('Y-m-d'));
    }

    private function query(Customer $customer): \Doctrine\ORM\QueryBuilder
    {
        return $this->em->createQueryBuilder()->select('e')->from(Quote::class, 'e')
            ->where('e.customer = :customer AND e.status IN (:visible)')
            ->setParameter('customer', $customer)->setParameter('visible', self::VISIBLE);
    }
}
