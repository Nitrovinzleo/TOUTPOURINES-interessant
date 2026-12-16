<?php

namespace App\Controller;

use App\Entity\Infraction;
use App\Exception\BusinessRuleException;
use App\Repository\InfractionRepository;
use App\Service\InfractionService;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Contrôleur des infractions (amendes et/ou pénalités).
 *
 * [ORAL - Consignes couvertes]
 * 1. POST /api/infractions : infliger une amende ou/et une pénalité à une écurie OU un pilote
 *    (protégé par ROLE_ADMIN à la fois dans security.yaml ET via #[IsGranted('ROLE_ADMIN')] -> défense en profondeur).
 * 2. GET  /api/infractions : lister toutes les infractions avec filtres combinables
 *    par écurie (`?teamId=1`), par pilote (`?driverId=1`) et par date (`?date=2026-09-06`).
 */
#[Route('/api/infractions')]
class InfractionController extends AbstractController
{
    public function __construct(
        private readonly InfractionRepository $infractionRepository,
        private readonly InfractionService $infractionService,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Liste toutes les infractions avec filtres optionnels : teamId (ou team), driverId (ou driver), date (YYYY-MM-DD).
     */
    #[Route('', name: 'api_infractions_list', methods: ['GET'])]
    public function list(Request $request): JsonResponse
    {
        try {
            // 1. Validation stricte des paramètres de filtre dans l'URL (query string)
            $teamParam = $request->query->get('teamId') ?? $request->query->get('team');
            $driverParam = $request->query->get('driverId') ?? $request->query->get('driver');
            $dateParam = $request->query->get('date');

            $teamId = null;
            if ($teamParam !== null && $teamParam !== '') {
                if (!ctype_digit((string) $teamParam) || (int) $teamParam <= 0) {
                    return new JsonResponse(
                        ['error' => 'Le filtre teamId doit être un entier positif.'],
                        Response::HTTP_BAD_REQUEST
                    );
                }
                $teamId = (int) $teamParam;
            }

            $driverId = null;
            if ($driverParam !== null && $driverParam !== '') {
                if (!ctype_digit((string) $driverParam) || (int) $driverParam <= 0) {
                    return new JsonResponse(
                        ['error' => 'Le filtre driverId doit être un entier positif.'],
                        Response::HTTP_BAD_REQUEST
                    );
                }
                $driverId = (int) $driverParam;
            }

            $date = null;
            if ($dateParam !== null && $dateParam !== '') {
                $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', (string) $dateParam);
                if ($parsed === false || $parsed->format('Y-m-d') !== (string) $dateParam) {
                    return new JsonResponse(
                        ['error' => 'Le filtre date doit respecter le format YYYY-MM-DD (ex: 2026-09-06).'],
                        Response::HTTP_BAD_REQUEST
                    );
                }
                $date = $parsed;
            }

            // 2. Requête filtrée en base de données via InfractionRepository
            $infractions = $this->infractionRepository->findByFilters($teamId, $driverId, $date);

            $data = array_map(fn (Infraction $infraction): array => $this->serializeInfraction($infraction), $infractions);

            return new JsonResponse([
                'count' => count($data),
                'filters' => [
                    'teamId' => $teamId,
                    'driverId' => $driverId,
                    'date' => $date?->format('Y-m-d'),
                ],
                'infractions' => $data,
            ], Response::HTTP_OK);
        } catch (\Throwable $exception) {
            $this->logger->error('Erreur lors de la récupération des infractions.', [
                'message' => $exception->getMessage(),
            ]);

            return new JsonResponse(
                ['error' => 'Une erreur interne est survenue.'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Inflige une amende et/ou une pénalité à une écurie OU un pilote.
     *
     * [ORAL - Double protection ROLE_ADMIN]
     * En plus de `access_control` dans `security.yaml`, l'attribut `#[IsGranted('ROLE_ADMIN')]`
     * garantit qu'un utilisateur simple (`ROLE_USER`) recevra automatiquement un code HTTP 403 Forbidden.
     */
    #[IsGranted('ROLE_ADMIN', message: 'Seul un administrateur peut infliger une infraction.')]
    #[Route('', name: 'api_infractions_create', methods: ['POST'])]
    public function create(Request $request): JsonResponse
    {
        try {
            $payload = json_decode($request->getContent(), true);
            if (!is_array($payload)) {
                return new JsonResponse(
                    ['error' => 'Le corps de la requête doit être un objet JSON valide.'],
                    Response::HTTP_BAD_REQUEST
                );
            }

            // Délégation au service métier InfractionService (qui gère aussi la suspension automatique si < 1 pt)
            $result = $this->infractionService->recordInfraction($payload);

            return new JsonResponse([
                'message' => 'Infraction enregistrée avec succès.',
                'driverSuspended' => $result['driverSuspended'],
                'infraction' => $this->serializeInfraction($result['infraction']),
            ], Response::HTTP_CREATED);
        } catch (BusinessRuleException $exception) {
            $body = ['error' => $exception->getMessage()];
            if ($exception->getDetails() !== []) {
                $body['details'] = $exception->getDetails();
            }

            return new JsonResponse($body, $exception->getStatusCode());
        } catch (\Throwable $exception) {
            $this->logger->error('Erreur lors de la création d\'une infraction.', [
                'message' => $exception->getMessage(),
            ]);

            return new JsonResponse(
                ['error' => 'Une erreur interne est survenue.'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }

    /**
     * Sérialise une infraction en tableau JSON clair.
     *
     * @return array<string, mixed>
     */
    private function serializeInfraction(Infraction $infraction): array
    {
        $driver = $infraction->getDriver();
        $team = $infraction->getTeam();

        return [
            'id' => $infraction->getId(),
            'raceName' => $infraction->getRaceName(),
            'description' => $infraction->getDescription(),
            'infractionDate' => $infraction->getInfractionDate()?->format(\DateTimeInterface::ATOM),
            'penaltyPoints' => $infraction->getPenaltyPoints(),
            'fineAmount' => $infraction->getFineAmount(),
            'targetType' => $driver !== null ? 'driver' : 'team',
            'driver' => $driver !== null ? [
                'id' => $driver->getId(),
                'firstName' => $driver->getFirstName(),
                'lastName' => $driver->getLastName(),
                'licencePoints' => $driver->getLicencePoints(),
                'status' => $driver->getStatus(),
                'teamId' => $driver->getTeam()?->getId(),
                'teamName' => $driver->getTeam()?->getName(),
            ] : null,
            'team' => $team !== null ? [
                'id' => $team->getId(),
                'name' => $team->getName(),
            ] : null,
        ];
    }
}
