<?php

namespace App\Repository;

use App\Entity\Driver;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Repository de l'entité Driver (Pilotes).
 *
 * @extends ServiceEntityRepository<Driver>
 */
class DriverRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Driver::class);
    }

    /**
     * Retourne uniquement les pilotes titulaires de la saison avec leur écurie et son moteur.
     *
     * [ORAL - Pourquoi un QueryBuilder avec innerJoin + addSelect ?]
     * 1. On filtre directement en SQL sur `d.role = :role` ('titulaire') avec un paramètre lié
     *    (protection contre les injections SQL).
     * 2. `innerJoin('d.team', 't')->addSelect('t')` charge l'écurie en même temps (pas de N+1).
     *
     * @return Driver[]
     */
    public function findAllStartersWithTeam(): array
    {
        return $this->createQueryBuilder('d')
            ->innerJoin('d.team', 't')
            ->addSelect('t')
            ->innerJoin('t.engine', 'e')
            ->addSelect('e')
            ->andWhere('d.role = :role')
            ->setParameter('role', Driver::ROLE_STARTER)
            ->orderBy('t.name', 'ASC')
            ->addOrderBy('d.lastName', 'ASC')
            ->getQuery()
            ->getResult();
    }
}
