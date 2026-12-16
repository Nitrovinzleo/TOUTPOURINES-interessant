<?php

namespace App\Controller;

use App\Entity\Driver;
use App\Entity\Team;
use App\Exception\BusinessRuleException;
use App\Repository\TeamRepository;
use App\Service\TeamDriverService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Contrôleur des écuries (Teams).
 *
 * [ORAL - Routes exposées]
 * - GET  /api/teams              : liste toutes les écuries avec leur moteur et leurs pilotes.
 * - GET  /api/teams/{id}         : détail d'une écurie (id strictement entier via requirements '\d+').
 * - PUT/PATCH /api/teams/{id}/drivers : consigne "Ajoutez une route permettant de modifier les pilotes d'une écurie".
 */
#[Route('/api/teams')]
class TeamController extends AbstractController
{
    public function __construct(
        private readonly TeamRepository $teamRepository,
        private readonly TeamDriverService $teamDriverService,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Liste toutes les écuries avec leur moteur et leurs pilotes.
     */
    #[Route('', name: 'api_teams_list', methods: ['GET'])]
    public function list(): JsonResponse
    {
        try {
            $teams = $this->teamRepository->findAllWithEngineAndDrivers();

            $data = array_map(fn (Team $team): array => $this->serializeTeam($team), $teams);

            return new JsonResponse($data, Response::HTTP_OK);
        } catch (\Throwable $exception) {
            // [ORAL] Consigne : "ne pas renvoyer d'infos sensibles sur l'API, utilisez les logs"
            $this->logger->error('Erreur lors de la récupération des écuries.', [
                'message' => $exception->getMessage(),
            ]);

            return new JsonResponse(
                ['error' => 'Une erreur interne est survenue.'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Détail d'une écurie par son identifiant.
     * [ORAL] `requirements: ['id' => '\d+']` + `int $id` assurent un typage strict dans l'URL.
     */
    #[Route('/{id}', name: 'api_teams_show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(int $id): JsonResponse
    {
        try {
            $team = $this->teamRepository->find($id);
            if (!$team) {
                return new JsonResponse(
                    ['error' => sprintf('Aucune écurie trouvée avec l\'identifiant %d.', $id)],
                    Response::HTTP_NOT_FOUND
                );
            }

            return new JsonResponse($this->serializeTeam($team), Response::HTTP_OK);
        } catch (\Throwable $exception) {
            $this->logger->error('Erreur lors de la récupération d\'une écurie.', [
                'teamId' => $id,
                'message' => $exception->getMessage(),
            ]);

            return new JsonResponse(
                ['error' => 'Une erreur interne est survenue.'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Consigne : "Ajoutez une route permettant de modifier les pilotes d'une écurie".
     *
     * [ORAL] Accepte PUT et PATCH sur /api/teams/{id}/drivers (avec id strictement numérique).
     * Toute la logique métier (max 3 pilotes, max 2 titulaires, validation) est déléguée à TeamDriverService.
     */
    #[Route('/{id}/drivers', name: 'api_teams_update_drivers', methods: ['PUT', 'PATCH'], requirements: ['id' => '\d+'])]
    public function updateDrivers(int $id, Request $request): JsonResponse
    {
        try {
            $team = $this->teamRepository->find($id);
            if (!$team) {
                return new JsonResponse(
                    ['error' => sprintf('Aucune écurie trouvée avec l\'identifiant %d.', $id)],
                    Response::HTTP_NOT_FOUND
                );
            }

            $payload = json_decode($request->getContent(), true);
            if (!is_array($payload)) {
                return new JsonResponse(
                    ['error' => 'Le corps de la requête doit être un objet JSON valide.'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            $updatedTeam = $this->teamDriverService->updateTeamDrivers($team, $payload);

            return new JsonResponse([
                'message' => 'Les pilotes de l\'écurie ont été mis à jour avec succès.',
                'team' => $this->serializeTeam($updatedTeam),
            ], Response::HTTP_OK);
        } catch (BusinessRuleException $exception) {
            $body = ['error' => $exception->getMessage()];
            if ($exception->getDetails() !== []) {
                $body['details'] = $exception->getDetails();
            }

            return new JsonResponse($body, $exception->getStatusCode());
        } catch (\Throwable $exception) {
            $this->logger->error('Erreur lors de la modification des pilotes d\'une écurie.', [
                'teamId' => $id,
                'message' => $exception->getMessage(),
            ]);

            return new JsonResponse(
                ['error' => 'Une erreur interne est survenue.'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Sérialise proprement une écurie en tableau prêt pour JSON (sans boucle infinie Doctrine).
     *
     * @return array<string, mixed>
     */
    private function serializeTeam(Team $team): array
    {
        $drivers = [];
        foreach ($team->getDrivers() as $driver) {
            $drivers[] = $this->serializeDriverSummary($driver);
        }

        return [
            'id' => $team->getId(),
            'name' => $team->getName(),
            'engine' => [
                'id' => $team->getEngine()?->getId(),
                'brand' => $team->getEngine()?->getBrand(),
            ],
            'driversCount' => count($drivers),
            'startersCount' => $team->countStarters(),
            'drivers' => $drivers,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function serializeDriverSummary(Driver $driver): array
    {
        return [
            'id' => $driver->getId(),
            'firstName' => $driver->getFirstName(),
            'lastName' => $driver->getLastName(),
            'role' => $driver->getRole(),
            'status' => $driver->getStatus(),
            'licencePoints' => $driver->getLicencePoints(),
            'f1StartDate' => $driver->getF1StartDate()?->format('Y-m-d'),
        ];
    }
}
