<?php

namespace App\Modules\CRM\Application\Service;

use App\Modules\CRM\Domain\Entity\Opportunity;
use App\Shared\Enum\OpportunityStage;

/**
 * Service for opportunity business logic and pipeline calculations.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class OpportunityService
{
    /**
     * Default probability values for each stage.
     */
    private const STAGE_PROBABILITIES = [
        OpportunityStage::PROSPECTING->value => 10,
        OpportunityStage::QUALIFICATION->value => 25,
        OpportunityStage::PROPOSAL->value => 50,
        OpportunityStage::NEGOTIATION->value => 75,
        OpportunityStage::WON->value => 100,
        OpportunityStage::LOST->value => 0,
    ];

    /**
     * Calculate forecasted value based on estimated value and stage probability.
     *
     * @return float Forecasted value (estimatedValue * probability / 100)
     */
    public function calculateForecastedValue(Opportunity $opportunity): float
    {
        $estimatedValue = $opportunity->getEstimatedValue() ?: 0.0;
        $probability = $this->getStageProbability($opportunity->getStage());

        return ($estimatedValue * $probability) / 100;
    }

    /**
     * Get probability percentage for a given stage.
     *
     * @return int Probability percentage (0-100)
     */
    public function getStageProbability(OpportunityStage $stage): int
    {
        return self::STAGE_PROBABILITIES[$stage->value] ?? 0;
    }

    /**
     * Update opportunity probability based on stage.
     */
    public function updateProbabilityByStage(Opportunity $opportunity): Opportunity
    {
        $probability = $this->getStageProbability($opportunity->getStage());
        $opportunity->setProbability($probability);

        return $opportunity;
    }

    /**
     * Calculate total pipeline value.
     *
     * @param Opportunity[] $opportunities
     *
     * @return float Total estimated value
     */
    public function calculateTotalPipelineValue(array $opportunities): float
    {
        $total = 0.0;
        foreach ($opportunities as $opportunity) {
            $total += $opportunity->getEstimatedValue() ?: 0.0;
        }

        return $total;
    }

    /**
     * Calculate total forecasted pipeline value.
     *
     * @param Opportunity[] $opportunities
     *
     * @return float Total forecasted value
     */
    public function calculateTotalForecastedValue(array $opportunities): float
    {
        $total = 0.0;
        foreach ($opportunities as $opportunity) {
            $total += $this->calculateForecastedValue($opportunity);
        }

        return $total;
    }

    /**
     * Get opportunities grouped by stage.
     *
     * @param Opportunity[] $opportunities
     *
     * @return array Opportunities grouped by stage
     */
    public function getOpportunitiesByStage(array $opportunities): array
    {
        $grouped = [];
        foreach ($opportunities as $opportunity) {
            $stage = $opportunity->getStage()->value;
            if (!isset($grouped[$stage])) {
                $grouped[$stage] = [];
            }
            $grouped[$stage][] = $opportunity;
        }

        return $grouped;
    }
}
