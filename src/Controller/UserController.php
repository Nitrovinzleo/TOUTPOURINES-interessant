<?php

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôleur de gestion des comptes utilisateurs (création de comptes API par un ADMIN).
 *
 * [ORAL] Ne renvoie jamais le mot de passe (ni en clair ni haché) dans la réponse JSON.
 */
#[Route('/api/users')]
class UserController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly UserPasswordHasherInterface $passwordHasher,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Permet à un administrateur de créer un nouvel utilisateur (ROLE_USER ou ROLE_ADMIN).
     */
    #[IsGranted('ROLE_ADMIN', message: 'Seul un administrateur peut créer un utilisateur.')]
    #[Route('', name: 'api_users_create', methods: ['POST'])]
    public function createUser(Request $request): JsonResponse
    {
        try {
            $payload = json_decode($request->getContent(), true);
            if (!is_array($payload)) {
                return new JsonResponse(
                    ['error' => 'Le corps de la requête doit être un objet JSON valide.'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            $username = isset($payload['username']) && is_string($payload['username']) ? trim($payload['username']) : '';
            $password = isset($payload['password']) && is_string($payload['password']) ? $payload['password'] : '';
            $isAdmin = $payload['isAdmin'] ?? false;

            if (mb_strlen($username) < 3 || mb_strlen($password) < 6) {
                return new JsonResponse(
                    ['error' => 'Le username (min 3 caractères) et le password (min 6 caractères) sont obligatoires.'],
                    Response::HTTP_UNPROCESSABLE_ENTITY
                );
            }

            if (!is_bool($isAdmin)) {
                return new JsonResponse(
                    ['error' => 'Le champ isAdmin doit être un booléen (true ou false).'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            if ($this->userRepository->findOneBy(['username' => $username]) !== null) {
                return new JsonResponse(
                    ['error' => 'Ce nom d\'utilisateur existe déjà.'],
                    Response::HTTP_CONFLICT
                );
            }

            $user = new User();
            $user->setUsername($username);
            $user->setRoles($isAdmin ? ['ROLE_ADMIN'] : ['ROLE_USER']);
            // [ORAL] Hachage sécurisé du mot de passe avant persistance en BDD
            $user->setPassword($this->passwordHasher->hashPassword($user, $password));

            $this->entityManager->persist($user);
            $this->entityManager->flush();

            return new JsonResponse([
                'message' => 'Utilisateur créé avec succès.',
                'user' => [
                    'id' => $user->getId(),
                    'username' => $user->getUsername(),
                    'roles' => $user->getRoles(),
                ],
            ], Response::HTTP_CREATED);
        } catch (\Throwable $exception) {
            $this->logger->error('Erreur lors de la création d\'un utilisateur.', [
                'message' => $exception->getMessage(),
            ]);

            return new JsonResponse(
                ['error' => 'Une erreur interne est survenue.'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }
}
