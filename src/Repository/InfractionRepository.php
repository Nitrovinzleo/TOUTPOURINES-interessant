<?php

namespace App\Repository;

use App\Entity\Infraction;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Repository de l'entité Infraction.
 *
 * @extends ServiceEntityRepository<Infraction>
 */
class InfractionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Infraction::class);
    }

    /**
     * Liste toutes les infractions avec filtres dynamiques optionnels et combinables :
     * - par écurie (`$teamId`) : inclut les infractions infligées directement à l'écurie
     *   ET celles infligées aux pilotes de cette écurie !
     * - par pilote (`$driverId`)
     * - par date (`$date`, format DateTimeImmutable : filtre toute la journée de 00:00:00 à 23:59:59)
     *
     * [ORAL - Pourquoi utiliser des paramètres liés (:teamId, :driverId, :start, :end) ?]
     * Doctrine utilise des requêtes préparées PDO : cela protège 100% contre les injections SQL.
     *
     * @return Infraction[]
     */
    public function findByFilters(?int $teamId, ?int $driverId, ?\DateTimeImmutable $date): array
    {
        $qb = $this->createQueryBuilder('i')
            ->leftJoin('i.driver', 'd')
            ->addSelect('d')
            ->leftJoin('d.team', 'dt')
            ->addSelect('dt')
            ->leftJoin('i.team', 't')
            ->addSelect('t')
            ->orderBy('i.infractionDate', 'DESC')
            ->addOrderBy('i.id', 'DESC');

        // Filtre par écurie : infraction directe sur l'écurie OU sur un pilote qui court pour cette écurie
        if ($teamId !== null) {
            $qb->andWhere('t.id = :teamId OR dt.id = :teamId')
                ->setParameter('teamId', $teamId);
        }

        // Filtre par pilote
        if ($driverId !== null) {
            $qb->andWhere('d.id = :driverId')
                ->setParameter('driverId', $driverId);
        }

        // Filtre par date (toute la journée de la date demandée, compatible MySQL DATETIME)
        if ($date !== null) {
            $startOfDay = $date->setTime(0, 0, 0);
            $endOfDay = $date->setTime(23, 59, 59);

            $qb->andWhere('i.infractionDate BETWEEN :startOfDay AND :endOfDay')
                ->setParameter('startOfDay', $startOfDay)
                ->setParameter('endOfDay', $endOfDay);
        }

        return $qb->getQuery()->getResult();
    }

    /**
     * Calcule le total des points de pénalité déjà infligés à un pilote.
     * [ORAL] Sert à garantir la règle "Il est impossible de dépasser 12 points d'infraction"
     * même en cumulant plusieurs infractions sur un même pilote.
     */
    public function getTotalPenaltyPointsForDriver(int $driverId): int
    {
        $sum = $this->createQueryBuilder('i')
            ->select('COALESCE(SUM(i.penaltyPoints), 0)')
            ->andWhere('i.driver = :driverId')
            ->setParameter('driverId', $driverId)
            ->getQuery()
            ->getSingleScalarResult();

        return (int) $sum;
    }
}
