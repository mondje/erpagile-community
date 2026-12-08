<?php

namespace App\Modules\CRM\Application\Service;

use App\Modules\CRM\Domain\Entity\Lead;
use App\Modules\CRM\Domain\Repository\LeadRepository;
use App\Shared\Enum\LeadStatus;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;

class LeadService
{
    private EntityManagerInterface $entityManager;
    private LeadRepository $leadRepository;

    public function __construct(EntityManagerInterface $entityManager, LeadRepository $leadRepository)
    {
        $this->entityManager = $entityManager;
        $this->leadRepository = $leadRepository;
    }

    public function createLead(array $data): Lead
    {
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

        // Calculate initial lead score
        $score = $this->calculateLeadScore($lead);
        $lead->setScore($score);

        $this->entityManager->persist($lead);
        $this->entityManager->flush();

        return $lead;
    }

    public function updateLead(Lead $lead, array $data): Lead
    {
        if (isset($data['firstName'])) {
            $lead->setFirstName($data['firstName']);
        }

        if (isset($data['lastName'])) {
            $lead->setLastName($data['lastName']);
        }

        if (isset($data['email'])) {
            $lead->setEmail($data['email']);
        }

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

        // Le statut n'était pas traité : la modification répondait 200 sans rien
        // enregistrer, et un prospect ne pouvait jamais avancer dans son cycle.
        if (isset($data['status'])) {
            $status = $data['status'] instanceof LeadStatus
                ? $data['status']
                : LeadStatus::tryFrom((string) $data['status']);

            if (null === $status) {
                throw new BadRequestException(sprintf('Statut de prospect inconnu : "%s".', (string) $data['status']));
            }

            $lead->setStatus($status);
        }

        // Recalculate lead score if relevant fields changed
        $score = $this->calculateLeadScore($lead);
        $lead->setScore($score);

        $this->entityManager->flush();

        return $lead;
    }

    public function convertLeadToOpportunity(Lead $lead): void
    {
        // This would typically create an opportunity from the lead
        // For now, we'll just update the lead status
        $lead->setStatus(LeadStatus::CONVERTED);
        $this->entityManager->flush();
    }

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

    public function getLeadsByStatus(string $status): array
    {
        return $this->leadRepository->findBy(['status' => $status]);
    }

    public function getLeadsBySource(string $source): array
    {
        return $this->leadRepository->findBy(['source' => $source]);
    }
}
