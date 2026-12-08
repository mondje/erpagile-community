<?php

namespace App\Repository;

use App\Entity\Log;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Log>
 *
 * @method Log|null find($id, $lockMode = null, $lockVersion = null)
 * @method Log|null findOneBy(array $criteria, array $orderBy = null)
 * @method Log[]    findAll()
 * @method Log[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 */
class LogRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Log::class);
    }

    /**
     * Trouver les logs récents, triés par date de création (descendant).
     *
     * @param int $limit Nombre maximum de logs à récupérer
     *
     * @return Log[]
     */
    public function findRecentLogs(int $limit = 10): array
    {
        return $this->createQueryBuilder('l')
            ->orderBy('l.createdAt', 'DESC')
            ->setMaxResults($limit)
            ->getQuery()
            ->getResult();
    }

    /**
     * Rechercher des logs par utilisateur.
     *
     * @param string $userId UUID de l'utilisateur
     *
     * @return Log[]
     */
    public function findByUser(string $userId): array
    {
        return $this->createQueryBuilder('l')
            ->join('l.user', 'u')
            ->andWhere('u.id = :userId')
            ->setParameter('userId', $userId, 'uuid')
            ->orderBy('l.createdAt', 'DESC')
            ->getQuery()
            ->getResult();
    }
}
