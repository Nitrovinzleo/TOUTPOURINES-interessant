<?php

namespace App\DataFixtures;

use App\Entity\Engine;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;

/**
 * Fixtures des marques de moteurs F1.
 * [ORAL] Les constantes REF_* permettent à TeamFixtures de récupérer ces objets via `getReference()`
 * sans refaire de requête SQL.
 */
class EngineFixtures extends Fixture
{
    public const string REF_FERRARI = 'engine_ferrari';
    public const string REF_MERCEDES = 'engine_mercedes';
    public const string REF_HONDA = 'engine_honda';
    public const string REF_RENAULT = 'engine_renault';

    public function load(ObjectManager $manager): void
    {
        $engines = [
            self::REF_FERRARI => 'Ferrari',
            self::REF_MERCEDES => 'Mercedes',
            self::REF_HONDA => 'Honda RBPT',
            self::REF_RENAULT => 'Renault',
        ];

        foreach ($engines as $reference => $brand) {
            $engine = new Engine();
            $engine->setBrand($brand);
            $manager->persist($engine);
            $this->addReference($reference, $engine);
        }

        $manager->flush();
    }
}
