<?php

namespace App\DataFixtures;

use App\Entity\Driver;
use App\Entity\Team;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Fixtures des 15 pilotes (5 écuries × 3 pilotes = 15 pilotes).
 *
 * [ORAL - Conformité exacte aux consignes]
 * - 3 pilotes par écurie (impossible d'en avoir plus de 3)
 * - Exactement 2 titulaires + 1 réserviste par écurie
 * - Tous les prénoms (3..50) et noms (3..150) respectent les longueurs imposées
 * - 12 points sur la licence par défaut, statut "actif"
 */
class DriverFixtures extends Fixture implements DependentFixtureInterface
{
    public const string REF_LECLERC = 'driver_leclerc';
    public const string REF_VERSTAPPEN = 'driver_verstappen';
    public const string REF_NORRIS = 'driver_norris';

    public function load(ObjectManager $manager): void
    {
        $driversData = [
            // 1. Scuderia Ferrari (2 titulaires + 1 réserviste)
            [self::REF_LECLERC, 'Charles', 'Leclerc', '2018-03-25', Driver::ROLE_STARTER, TeamFixtures::REF_FERRARI],
            [null, 'Lewis', 'Hamilton', '2007-03-18', Driver::ROLE_STARTER, TeamFixtures::REF_FERRARI],
            [null, 'Oliver', 'Bearman', '2024-03-09', Driver::ROLE_RESERVE, TeamFixtures::REF_FERRARI],

            // 2. Red Bull Racing (2 titulaires + 1 réserviste)
            [self::REF_VERSTAPPEN, 'Max', 'Verstappen', '2015-03-15', Driver::ROLE_STARTER, TeamFixtures::REF_RED_BULL],
            [null, 'Liam', 'Lawson', '2023-08-27', Driver::ROLE_STARTER, TeamFixtures::REF_RED_BULL],
            [null, 'Yuki', 'Tsunoda', '2021-03-28', Driver::ROLE_RESERVE, TeamFixtures::REF_RED_BULL],

            // 3. Mercedes-AMG Petronas (2 titulaires + 1 réserviste)
            [null, 'George', 'Russell', '2019-03-17', Driver::ROLE_STARTER, TeamFixtures::REF_MERCEDES],
            [null, 'Andrea', 'Antonelli', '2025-03-16', Driver::ROLE_STARTER, TeamFixtures::REF_MERCEDES],
            [null, 'Valtteri', 'Bottas', '2013-03-17', Driver::ROLE_RESERVE, TeamFixtures::REF_MERCEDES],

            // 4. McLaren F1 Team (2 titulaires + 1 réserviste)
            [self::REF_NORRIS, 'Lando', 'Norris', '2019-03-17', Driver::ROLE_STARTER, TeamFixtures::REF_MCLAREN],
            [null, 'Oscar', 'Piastri', '2023-03-05', Driver::ROLE_STARTER, TeamFixtures::REF_MCLAREN],
            [null, 'Pato', 'OWard', '2024-10-25', Driver::ROLE_RESERVE, TeamFixtures::REF_MCLAREN],

            // 5. Alpine F1 Team (2 titulaires + 1 réserviste)
            [null, 'Pierre', 'Gasly', '2017-10-01', Driver::ROLE_STARTER, TeamFixtures::REF_ALPINE],
            [null, 'Jack', 'Doohan', '2024-12-08', Driver::ROLE_STARTER, TeamFixtures::REF_ALPINE],
            [null, 'Franco', 'Colapinto', '2024-09-01', Driver::ROLE_RESERVE, TeamFixtures::REF_ALPINE],
        ];

        foreach ($driversData as [$reference, $firstName, $lastName, $startDate, $role, $teamRef]) {
            $driver = new Driver();
            $driver->setFirstName($firstName);
            $driver->setLastName($lastName);
            $driver->setLicencePoints(Driver::DEFAULT_LICENCE_POINTS);
            $driver->setF1StartDate(new \DateTimeImmutable($startDate));
            $driver->setRole($role);
            $driver->setStatus(Driver::STATUS_ACTIVE);
            $driver->setTeam($this->getReference($teamRef, Team::class));

            $manager->persist($driver);

            if ($reference !== null) {
                $this->addReference($reference, $driver);
            }
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            TeamFixtures::class,
        ];
    }
}
