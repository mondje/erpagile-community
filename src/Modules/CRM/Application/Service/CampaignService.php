<?php

declare(strict_types=1);

namespace App\Modules\CRM\Application\Service;

use App\Modules\CRM\Domain\Entity\Campaign;
use App\Modules\CRM\Domain\Entity\Contact;
use App\Modules\CRM\Domain\Entity\EmailTemplate;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Service for managing marketing campaigns.
 *
 * @author N'guessan N'cho N'tamon Stéphane <lazapap2018@gmail.com>
 */
class CampaignService
{
    private EntityManagerInterface $em;

    public function __construct(EntityManagerInterface $em)
    {
        $this->em = $em;
    }

    /**
     * Get all campaigns.
     *
     * @return Campaign[] Array of campaigns
     */
    public function getAllCampaigns(): array
    {
        return $this->em->getRepository(Campaign::class)->findAll();
    }

    /**
     * Get campaign by ID.
     */
    public function getCampaignById(string $id): ?Campaign
    {
        return $this->em->getRepository(Campaign::class)->find($id);
    }

    /**
     * Create a new campaign.
     */
    public function createCampaign(
        string $name,
        ?string $description,
        \DateTimeImmutable $startDate,
        ?\DateTimeImmutable $endDate,
        EmailTemplate $emailTemplate,
    ): Campaign {
        $campaign = new Campaign();
        $campaign->setName($name);
        $campaign->setDescription($description);
        $campaign->setStartDate($startDate);
        $campaign->setEndDate($endDate);
        $campaign->setEmailTemplate($emailTemplate);

        $this->em->persist($campaign);
        $this->em->flush();

        return $campaign;
    }

    /**
     * Update an existing campaign.
     */
    public function updateCampaign(
        Campaign $campaign,
        ?string $name = null,
        ?string $description = null,
        ?\DateTimeImmutable $startDate = null,
        ?\DateTimeImmutable $endDate = null,
        ?EmailTemplate $emailTemplate = null,
    ): Campaign {
        if (null !== $name) {
            $campaign->setName($name);
        }
        if (null !== $description) {
            $campaign->setDescription($description);
        }
        if (null !== $startDate) {
            $campaign->setStartDate($startDate);
        }
        if (null !== $endDate) {
            $campaign->setEndDate($endDate);
        }
        if (null !== $emailTemplate) {
            $campaign->setEmailTemplate($emailTemplate);
        }

        $this->em->flush();

        return $campaign;
    }

    /**
     * Delete a campaign.
     */
    public function deleteCampaign(Campaign $campaign): void
    {
        $this->em->remove($campaign);
        $this->em->flush();
    }

    /**
     * Add target contacts to a campaign.
     *
     * @param Contact[] $contacts
     */
    public function addTargetContacts(Campaign $campaign, array $contacts): Campaign
    {
        foreach ($contacts as $contact) {
            $campaign->addTargetContact($contact);
        }

        $this->em->flush();

        return $campaign;
    }

    /**
     * Remove target contacts from a campaign.
     *
     * @param Contact[] $contacts
     */
    public function removeTargetContacts(Campaign $campaign, array $contacts): Campaign
    {
        foreach ($contacts as $contact) {
            $campaign->removeTargetContact($contact);
        }

        $this->em->flush();

        return $campaign;
    }

    /**
     * Get campaigns by status.
     *
     * @return Campaign[] Array of campaigns
     */
    public function getCampaignsByStatus(string $status): array
    {
        return $this->em->getRepository(Campaign::class)->findBy(['status' => $status]);
    }

    /**
     * Get campaigns targeting a specific contact.
     *
     * @return Campaign[] Array of campaigns
     */
    public function getCampaignsByTargetContact(Contact $contact): array
    {
        $qb = $this->em->createQueryBuilder();
        $qb->select('c')
            ->from('App\Modules\CRM\Domain\Entity\Campaign', 'c')
            ->innerJoin('c.targetContacts', 'ct')
            ->where('ct = :contact')
            ->setParameter('contact', $contact);

        return $qb->getQuery()->getResult();
    }

    /**
     * Send campaign (simplified - in reality this would integrate with an email service).
     *
     * @return array Result of the send operation
     */
    public function sendCampaign(Campaign $campaign): array
    {
        // Validate campaign can be sent
        if (\App\Shared\Enum\CampaignStatus::DRAFT !== $campaign->getStatus()) {
            return [
                'success' => false,
                'message' => 'Only draft campaigns can be sent',
            ];
        }

        if ($campaign->getTargetContacts()->isEmpty()) {
            return [
                'success' => false,
                'message' => 'Campaign must have at least one target contact',
            ];
        }

        // In a real implementation, this would send emails via an email service
        // For now, we'll just mark the campaign as active
        $campaign->setStatus(\App\Shared\Enum\CampaignStatus::ACTIVE);
        $this->em->flush();

        return [
            'success' => true,
            'message' => 'Campaign sent successfully',
            'sentTo' => $campaign->getTargetContacts()->count(),
        ];
    }

    /**
     * Pause a campaign.
     */
    public function pauseCampaign(Campaign $campaign): Campaign
    {
        if (\App\Shared\Enum\CampaignStatus::ACTIVE === $campaign->getStatus()) {
            $campaign->setStatus(\App\Shared\Enum\CampaignStatus::PAUSED);
            $this->em->flush();
        }

        return $campaign;
    }

    /**
     * Resume a paused campaign.
     */
    public function resumeCampaign(Campaign $campaign): Campaign
    {
        if (\App\Shared\Enum\CampaignStatus::PAUSED === $campaign->getStatus()) {
            $campaign->setStatus(\App\Shared\Enum\CampaignStatus::ACTIVE);
            $this->em->flush();
        }

        return $campaign;
    }

    /**
     * Complete a campaign.
     */
    public function completeCampaign(Campaign $campaign): Campaign
    {
        if (\App\Shared\Enum\CampaignStatus::ACTIVE === $campaign->getStatus()
            || \App\Shared\Enum\CampaignStatus::PAUSED === $campaign->getStatus()) {
            $campaign->setStatus(\App\Shared\Enum\CampaignStatus::COMPLETED);
            $this->em->flush();
        }

        return $campaign;
    }
}
