<?php

namespace App\Repository;

use App\Entity\Team;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Repository de l'entité Team (Écuries).
 *
 * @extends ServiceEntityRepository<Team>
 */
class TeamRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Team::class);
    }

    /**
     * Récupère toutes les écuries avec leur moteur et leurs pilotes en une seule requête SQL (JOIN).
     * [ORAL] Évite le problème "N+1 queries" de Doctrine quand on parcourt la liste des écuries.
     *
     * @return Team[]
     */
    public function findAllWithEngineAndDrivers(): array
    {
        return $this->createQueryBuilder('t')
            ->innerJoin('t.engine', 'e')
            ->addSelect('e')
            ->leftJoin('t.drivers', 'd')
            ->addSelect('d')
            ->orderBy('t.name', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
