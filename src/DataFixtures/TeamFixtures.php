<?php

namespace App\DataFixtures;

use App\Entity\Engine;
use App\Entity\Team;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Common\DataFixtures\DependentFixtureInterface;
use Doctrine\Persistence\ObjectManager;

/**
 * Fixtures des 5 écuries de Formule 1 (consigne : "à minima 5").
 *
 * [ORAL - Pourquoi implémenter DependentFixtureInterface ?]
 * Pour imposer l'ordre de chargement des fixtures : EngineFixtures DOIT tourner avant TeamFixtures
 * car chaque écurie a besoin d'un moteur existant (`nullable: false`).
 */
class TeamFixtures extends Fixture implements DependentFixtureInterface
{
    public const string REF_FERRARI = 'team_ferrari';
    public const string REF_RED_BULL = 'team_red_bull';
    public const string REF_MERCEDES = 'team_mercedes';
    public const string REF_MCLAREN = 'team_mclaren';
    public const string REF_ALPINE = 'team_alpine';

    public function load(ObjectManager $manager): void
    {
        $teamsData = [
            self::REF_FERRARI => ['Scuderia Ferrari', EngineFixtures::REF_FERRARI],
            self::REF_RED_BULL => ['Red Bull Racing', EngineFixtures::REF_HONDA],
            self::REF_MERCEDES => ['Mercedes-AMG Petronas', EngineFixtures::REF_MERCEDES],
            self::REF_MCLAREN => ['McLaren F1 Team', EngineFixtures::REF_MERCEDES],
            self::REF_ALPINE => ['Alpine F1 Team', EngineFixtures::REF_RENAULT],
        ];

        foreach ($teamsData as $reference => [$name, $engineRef]) {
            $team = new Team();
            $team->setName($name);
            $team->setEngine($this->getReference($engineRef, Engine::class));

            $manager->persist($team);
            $this->addReference($reference, $team);
        }

        $manager->flush();
    }

    public function getDependencies(): array
    {
        return [
            EngineFixtures::class,
        ];
    }
}
