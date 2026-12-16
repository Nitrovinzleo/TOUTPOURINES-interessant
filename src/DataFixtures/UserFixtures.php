<?php

namespace App\DataFixtures;

use App\Entity\User;
use Doctrine\Bundle\FixturesBundle\Fixture;
use Doctrine\Persistence\ObjectManager;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Fixtures des utilisateurs (comptes de test pour l'authentification JWT).
 *
 * [ORAL - Pourquoi injecter UserPasswordHasherInterface dans la fixture ?]
 * Pour hacher les mots de passe avec le même algorithme que l'application (security.yaml)
 * et ne jamais insérer de mots de passe en clair dans MySQL.
 */
class UserFixtures extends Fixture
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher
    ) {
    }

    public function load(ObjectManager $manager): void
    {
        // Compte administrateur FIA : peut infliger des infractions (POST /api/infractions) et tout consulter
        $admin = new User();
        $admin->setUsername('admin');
        $admin->setRoles(['ROLE_ADMIN']);
        $admin->setPassword($this->passwordHasher->hashPassword($admin, 'admin123'));
        $manager->persist($admin);

        // Compte utilisateur standard : peut consulter les routes protégées, mais reçoit 403 sur POST /api/infractions
        $user = new User();
        $user->setUsername('user');
        $user->setRoles(['ROLE_USER']);
        $user->setPassword($this->passwordHasher->hashPassword($user, 'user123'));
        $manager->persist($user);

        $manager->flush();
    }
}
