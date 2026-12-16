<?php

namespace App\Repository;

use App\Entity\Engine;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Repository de l'entité Engine.
 * [ORAL] Hérite de ServiceEntityRepository : Symfony l'enregistre automatiquement comme service injectable.
 *
 * @extends ServiceEntityRepository<Engine>
 */
class EngineRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Engine::class);
    }
}
