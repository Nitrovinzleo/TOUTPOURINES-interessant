<?php

// src/Controller/UserController.php
namespace App\Controller;

use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Routing\Attribute\Route;
use Psr\Log\LoggerInterface;
use App\Entity\User;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\Attribute\IsGranted;

class UserController
{
    #[IsGranted('ROLE_ADMIN', message: 'You are not allowed to create a user.')]
    #[Route('/user/add/{isAdmin}', name: 'create_user', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function createUser(
        EntityManagerInterface $entityManager,
        Request $request,
        LoggerInterface $logger,
        int $isAdmin,
        UserPasswordHasherInterface $passwordHasher
    ): Response {
        try {
            $body = json_decode($request->getContent(), true);

            $user = new User();
            $user->setUsername($body['username']);
            if ($isAdmin == 1) {
                $user->setRoles(['ROLE_ADMIN']);
            } elseif ($isAdmin == 0) {
                $user->setRoles(['ROLE_USER']);
            } else {
                return new Response("This option doesn't exists for the role", 400);
            }
            // hash the password (based on the security.yaml config for the $user class)
            $hashedPassword = $passwordHasher->hashPassword(
                $user,
                $body['password']
            );
            $user->setPassword($hashedPassword);

            $entityManager->persist($user);
            $entityManager->flush();

            return new Response('Saved new user with id ' . $user->getId());
        } catch (\Exception $exception) {
            $logger->error($exception->getMessage());
            return new Response('Something went wrong', 500);
        }
    }
}
