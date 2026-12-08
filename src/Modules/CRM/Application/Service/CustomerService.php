<?php

namespace App\Modules\CRM\Application\Service;

use App\Modules\CRM\Domain\Entity\Customer;
use App\Modules\CRM\Domain\Entity\CustomerInteraction;
use App\Modules\CRM\Domain\Entity\Lead;
use App\Modules\CRM\Domain\Entity\Opportunity;
use App\Shared\Enum\InteractionType;
use App\Shared\Enum\OpportunityStatus;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service for customer 360° view functionality and aggregations.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class CustomerService
{
    private EntityManagerInterface $em;
    private OpportunityService $opportunityService;

    public function __construct(EntityManagerInterface $em, OpportunityService $opportunityService)
    {
        $this->em = $em;
        $this->opportunityService = $opportunityService;
    }

    /**
     * Get customer 360° view data.
     *
     * @return array customer 360° data including interactions, opportunities, leads, etc
     */
    public function getCustomer360View(Customer $customer): array
    {
        $interactions = $this->getCustomerInteractions($customer);
        $opportunities = $this->getCustomerOpportunities($customer);
        $leads = $this->getCustomerLeads($customer);

        return [
            'customer' => $customer,
            'interactions' => $interactions,
            'opportunities' => $opportunities,
            'leads' => $leads,
            'stats' => [
                'totalInteractions' => count($interactions),
                'totalOpportunities' => count($opportunities),
                'openOpportunities' => count(array_filter($opportunities, fn ($opp) => OpportunityStatus::OPEN === $opp->getStatus())),
                'wonOpportunities' => count(array_filter($opportunities, fn ($opp) => OpportunityStatus::WON === $opp->getStatus())),
                'totalLeads' => count($leads),
                'totalEstimatedValue' => array_sum(array_map(fn ($opp) => $opp->getEstimatedValue() ?: 0, $opportunities)),
                'totalForecastedValue' => array_sum(array_map(fn ($opp) => $this->opportunityService->calculateForecastedValue($opp), $opportunities)),
                'lastInteractionDate' => $this->getLastInteractionDate($interactions),
                'interactionBreakdown' => $this->getInteractionTypeBreakdown($interactions),
            ],
        ];
    }

    /**
     * Get all interactions for a customer.
     *
     * @return CustomerInteraction[] Array of interactions ordered by date descending
     */
    public function getCustomerInteractions(Customer $customer): array
    {
        return $this->em->getRepository(CustomerInteraction::class)->findBy(
            ['customer' => $customer],
            ['interactionDate' => 'DESC']
        );
    }

    /**
     * Get all opportunities for a customer.
     *
     * @return Opportunity[] Array of opportunities
     */
    public function getCustomerOpportunities(Customer $customer): array
    {
        return $this->em->getRepository(Opportunity::class)->findBy(
            ['customer' => $customer]
        );
    }

    /**
     * Get all leads for a customer.
     *
     * @return Lead[] Array of leads
     */
    public function getCustomerLeads(Customer $customer): array
    {
        return $this->em->getRepository(Lead::class)->findBy(
            ['customer' => $customer]
        );
    }

    /**
     * Get the most recent interaction date.
     *
     * @param CustomerInteraction[] $interactions
     *
     * @return string|null ISO date string of most recent interaction or null if none
     */
    private function getLastInteractionDate(array $interactions): ?string
    {
        if (empty($interactions)) {
            return null;
        }

        $dates = array_map(fn ($interaction) => $interaction->getInteractionDate(), $interactions);
        $mostRecent = max($dates);

        return $mostRecent->format('Y-m-d H:i:s');
    }

    /**
     * Get breakdown of interactions by type.
     *
     * @param CustomerInteraction[] $interactions
     *
     * @return array Count of each interaction type
     */
    private function getInteractionTypeBreakdown(array $interactions): array
    {
        // Toutes les catégories partent de zéro : une répartition qui n'expose
        // que les types rencontrés fait disparaître les autres de la vue, et le
        // lecteur ne peut pas distinguer « aucun appel » de « catégorie non
        // suivie ». L'ordre suit celui de l'énumération, donc reste stable.
        $breakdown = [];
        foreach (InteractionType::cases() as $type) {
            $breakdown[$type->value] = 0;
        }

        foreach ($interactions as $interaction) {
            ++$breakdown[$interaction->getType()->value];
        }

        return $breakdown;
    }

    /**
     * Calculate customer lifetime value (simple version based on won opportunities).
     *
     * @return float Estimated lifetime value
     */
    public function calculateCustomerLifetimeValue(Customer $customer): float
    {
        $wonOpportunities = array_filter(
            $this->getCustomerOpportunities($customer),
            fn ($opp) => OpportunityStatus::WON === $opp->getStatus()
        );

        return array_sum(array_map(fn ($opp) => $opp->getEstimatedValue() ?: 0, $wonOpportunities));
    }

    /**
     * Get upcoming interactions (next 7 days).
     *
     * @return CustomerInteraction[] Array of upcoming interactions
     */
    public function getUpcomingInteractions(Customer $customer): array
    {
        $now = new \DateTimeImmutable();
        $nextWeek = $now->modify('+7 days');

        $qb = $this->em->createQueryBuilder();
        $qb->select('ci')
            ->from(CustomerInteraction::class, 'ci')
            ->where('ci.customer = :customer')
            ->andWhere('ci.interactionDate BETWEEN :now AND :nextWeek')
            ->orderBy('ci.interactionDate', 'ASC')
            ->setParameter('customer', $customer)
            ->setParameter('now', $now)
            ->setParameter('nextWeek', $nextWeek);

        return $qb->getQuery()->getResult();
    }
}
