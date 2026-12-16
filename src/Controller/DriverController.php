<?php

namespace App\Controller;

use App\Entity\Driver;
use App\Repository\DriverRepository;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Contrôleur des pilotes (Drivers).
 *
 * [ORAL - Consigne couverte]
 * "Ajoutez une route permettant de lister les pilotes titulaires de la saison uniquement
 * avec leur écurie associée."
 */
#[Route('/api/drivers')]
class DriverController extends AbstractController
{
    public function __construct(
        private readonly DriverRepository $driverRepository,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Retourne uniquement les pilotes titulaires (`role = 'titulaire'`) avec leur écurie associée.
     * [ORAL] On ne retourne jamais les réservistes sur cette route : le filtre est fait en SQL dans DriverRepository.
     */
    #[Route('/starters', name: 'api_drivers_starters', methods: ['GET'])]
    public function listStarters(): JsonResponse
    {
        try {
            $starters = $this->driverRepository->findAllStartersWithTeam();

            $data = array_map(static function (Driver $driver): array {
                $team = $driver->getTeam();

                return [
                    'id' => $driver->getId(),
                    'firstName' => $driver->getFirstName(),
                    'lastName' => $driver->getLastName(),
                    'role' => $driver->getRole(),
                    'status' => $driver->getStatus(),
                    'licencePoints' => $driver->getLicencePoints(),
                    'f1StartDate' => $driver->getF1StartDate()?->format('Y-m-d'),
                    'team' => [
                        'id' => $team?->getId(),
                        'name' => $team?->getName(),
                        'engineBrand' => $team?->getEngine()?->getBrand(),
                    ],
                ];
            }, $starters);

            return new JsonResponse([
                'count' => count($data),
                'starters' => $data,
            ], Response::HTTP_OK);
        } catch (\Throwable $exception) {
            $this->logger->error('Erreur lors de la récupération des pilotes titulaires.', [
                'message' => $exception->getMessage(),
            ]);

            return new JsonResponse(
                ['error' => 'Une erreur interne est survenue.'],
                Response::HTTP_INTERNAL_SERVER_ERROR
            );
        }
    }
}
