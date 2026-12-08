<?php

namespace App\Modules\CRM\Domain\Repository;

use App\Modules\CRM\Domain\Entity\Lead;
use App\Repository\EntityRepository;
use Doctrine\ORM\EntityManagerInterface;

class LeadRepository extends EntityRepository
{
    public function __construct(EntityManagerInterface $entityManager)
    {
        parent::__construct($entityManager, Lead::class);
    }

    public function findByCompanyId(string $companyId): array
    {
        return $this->findBy(['company' => $companyId]);
    }

    public function findByStatus(string $status): array
    {
        return $this->findBy(['status' => $status]);
    }

    public function findBySource(string $source): array
    {
        return $this->findBy(['source' => $source]);
    }

    public function findHighScoreLeads(int $minScore = 50): array
    {
        $qb = $this->createQueryBuilder('l')
            ->where('l.score >= :minScore')
            ->setParameter('minScore', $minScore)
            ->orderBy('l.score', 'DESC');

        return $qb->getQuery()->getResult();
    }
}
