<?php

namespace App\DataFixtures;

use App\Entity\Driver;
use App\Entity\Infraction;
use App\Entity\Team;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Fixtures d'historique d'infractions initiales pour pouvoir tester immédiatement GET /api/infractions
 * et ses filtres (par écurie, par pilote, par date).
 */
class InfractionFixtures extends Fixture implements DependentFixtureInterface
{
    public function load(ObjectManager $manager): void
    {
        $verstappen = $this->getReference(DriverFixtures::REF_VERSTAPPEN, Driver::class);
        $leclerc = $this->getReference(DriverFixtures::REF_LECLERC, Driver::class);
        $ferrari = $this->getReference(TeamFixtures::REF_FERRARI, Team::class);

        // 1. Pénalité en points sur un pilote (Verstappen passe à 10 points)
        $inf1 = new Infraction();
        $inf1->setRaceName('Grand Prix de Monaco');
        $inf1->setDescription('Non-respect des limites de piste répété au virage 10.');
        $inf1->setInfractionDate(new \DateTimeImmutable('2026-05-24 15:42:00'));
        $inf1->setPenaltyPoints(2);
        $inf1->setDriver($verstappen);
        $verstappen->setLicencePoints($verstappen->getLicencePoints() - 2);
        $manager->persist($inf1);

        // 2. Amende ET pénalité sur un pilote (Leclerc passe à 9 points)
        $inf2 = new Infraction();
        $inf2->setRaceName('Grand Prix de Monza');
        $inf2->setDescription('Excès de vitesse dans la voie des stands (92 km/h au lieu de 80 km/h) et manœuvre dangereuse.');
        $inf2->setInfractionDate(new \DateTimeImmutable('2026-09-06 16:15:00'));
        $inf2->setPenaltyPoints(3);
        $inf2->setFineAmount(10000.0);
        $inf2->setDriver($leclerc);
        $leclerc->setLicencePoints($leclerc->getLicencePoints() - 3);
        $manager->persist($inf2);

        // 3. Amende uniquement sur une écurie (Scuderia Ferrari)
        $inf3 = new Infraction();
        $inf3->setRaceName('Grand Prix de Monza');
        $inf3->setDescription('Relâchement dangereux en pit-lane (unsafe release) lors du 2e arrêt.');
        $inf3->setInfractionDate(new \DateTimeImmutable('2026-09-06 16:30:00'));
        $inf3->setFineAmount(25000.0);
        $inf3->setTeam($ferrari);
        $manager->persist($inf3);

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            DriverFixtures::class,
            TeamFixtures::class,
        ];
    }
}
