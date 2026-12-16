<?php

namespace App\Service;

use App\Entity\Driver;
use App\Entity\Infraction;
use App\Exception\BusinessRuleException;
use App\Repository\DriverRepository;
use App\Repository\InfractionRepository;
use App\Repository\TeamRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Service métier de gestion des infractions F1 (amendes et/ou pénalités).
 *
 * [ORAL - Quelle consigne précise remplit ce service ?]
 * "Ajoutez un service se déclenchant lors de l'ajout d'une infraction, si le pilote possède
 * moins de 1 point, il passe en statut 'suspendu'."
 *
 * Il centralise aussi toutes les règles métier liées aux infractions :
 * 1. Cible exclusive : un pilote OU une écurie (jamais les deux, jamais aucun).
 * 2. Sanction : amende en euros OU/ET pénalité en points.
 * 3. Plafond strict : impossible de dépasser 12 points d'infraction (ni sur une infraction, ni en cumulé).
 * 4. Déduction automatique des points sur la licence du pilote + passage en statut "suspendu" si < 1 point.
 */
class InfractionService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DriverRepository $driverRepository,
        private readonly TeamRepository $teamRepository,
        private readonly InfractionRepository $infractionRepository,
        private readonly ValidatorInterface $validator,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Enregistre une nouvelle infraction et applique ses conséquences sur le pilote concerné.
     *
     * @param array<string, mixed> $payload Données JSON décodées de la requête
     *
     * @return array{infraction: Infraction, driverSuspended: bool}
     */
    public function recordInfraction(array $payload): array
    {
        // 1. Vérifier que la cible est exclusive : driverId OU teamId (XOR)
        $hasDriverId = isset($payload['driverId']) && $payload['driverId'] !== null;
        $hasTeamId = isset($payload['teamId']) && $payload['teamId'] !== null;

        if ($hasDriverId === $hasTeamId) {
            throw new BusinessRuleException(
                'Vous devez cibler soit un pilote (driverId), soit une écurie (teamId), mais pas les deux.',
                Response::HTTP_BAD_REQUEST
            );
        }

        // 2. Vérifier qu'au moins une sanction est fournie : penaltyPoints OU/ET fineAmount
        $hasPenalty = array_key_exists('penaltyPoints', $payload) && $payload['penaltyPoints'] !== null;
        $hasFine = array_key_exists('fineAmount', $payload) && $payload['fineAmount'] !== null;

        if (!$hasPenalty && !$hasFine) {
            throw new BusinessRuleException(
                'Vous devez fournir au moins une pénalité en points (penaltyPoints) ou une amende en euros (fineAmount).',
                Response::HTTP_BAD_REQUEST
            );
        }

        // 3. Charger la cible (pilote OU écurie) avec vérification stricte du type entier
        $driver = null;
        $team = null;

        if ($hasDriverId) {
            if (!is_int($payload['driverId']) || $payload['driverId'] <= 0) {
                throw new BusinessRuleException('driverId doit être un entier positif.', Response::HTTP_BAD_REQUEST);
            }

            $driver = $this->driverRepository->find($payload['driverId']);
            if (!$driver) {
                throw new BusinessRuleException(
                    sprintf('Aucun pilote trouvé avec l\'identifiant %d.', $payload['driverId']),
                    Response::HTTP_NOT_FOUND
                );
            }
        }

        if ($hasTeamId) {
            if (!is_int($payload['teamId']) || $payload['teamId'] <= 0) {
                throw new BusinessRuleException('teamId doit être un entier positif.', Response::HTTP_BAD_REQUEST);
            }

            $team = $this->teamRepository->find($payload['teamId']);
            if (!$team) {
                throw new BusinessRuleException(
                    sprintf('Aucune écurie trouvée avec l\'identifiant %d.', $payload['teamId']),
                    Response::HTTP_NOT_FOUND
                );
            }
        }

        // 4. Vérifier et parser les champs obligatoires et optionnels
        $raceName = isset($payload['raceName']) && is_string($payload['raceName']) ? trim($payload['raceName']) : '';
        $description = isset($payload['description']) && is_string($payload['description']) ? trim($payload['description']) : '';

        $infractionDate = new \DateTimeImmutable();
        if (isset($payload['infractionDate']) && is_string($payload['infractionDate']) && $payload['infractionDate'] !== '') {
            try {
                $infractionDate = new \DateTimeImmutable($payload['infractionDate']);
            } catch (\Exception) {
                throw new BusinessRuleException(
                    'Format de date invalide pour infractionDate (attendu : ISO 8601 ou YYYY-MM-DD HH:MM:SS).',
                    Response::HTTP_BAD_REQUEST
                );
            }
        }

        $penaltyPoints = null;
        if ($hasPenalty) {
            if (!is_int($payload['penaltyPoints'])) {
                throw new BusinessRuleException('penaltyPoints doit être un nombre entier.', Response::HTTP_BAD_REQUEST);
            }
            $penaltyPoints = $payload['penaltyPoints'];

            // [ORAL] Consigne : "Il est impossible de dépasser 12 points d'infraction"
            if ($penaltyPoints < 1 || $penaltyPoints > Infraction::MAX_PENALTY_POINTS) {
                throw new BusinessRuleException(
                    sprintf('Impossible d\'infliger plus de %d points d\'infraction (valeur entre 1 et 12).', Infraction::MAX_PENALTY_POINTS),
                    Response::HTTP_UNPROCESSABLE_ENTITY
                );
            }
        }

        $fineAmount = null;
        if ($hasFine) {
            if (!is_int($payload['fineAmount']) && !is_float($payload['fineAmount'])) {
                throw new BusinessRuleException('fineAmount doit être un montant numérique en euros.', Response::HTTP_BAD_REQUEST);
            }
            $fineAmount = (float) $payload['fineAmount'];
            if ($fineAmount <= 0) {
                throw new BusinessRuleException('Le montant de l\'amende doit être strictement supérieur à 0 €.', Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        // 5. Contrôle du plafond cumulé de 12 points pour un pilote
        if ($driver !== null && $penaltyPoints !== null) {
            $alreadyInflicted = $this->infractionRepository->getTotalPenaltyPointsForDriver((int) $driver->getId());
            if (($alreadyInflicted + $penaltyPoints) > Infraction::MAX_PENALTY_POINTS) {
                throw new BusinessRuleException(
                    sprintf(
                        'Impossible de dépasser %d points d\'infraction pour ce pilote (déjà %d point(s) d\'infraction, %d point(s) restant(s) sur sa licence).',
                        Infraction::MAX_PENALTY_POINTS,
                        $alreadyInflicted,
                        $driver->getLicencePoints()
                    ),
                    Response::HTTP_UNPROCESSABLE_ENTITY
                );
            }
        }

        // 6. Construire l'entité Infraction et exécuter le Validator Symfony (attributs #[Assert\*])
        $infraction = new Infraction();
        $infraction->setRaceName($raceName);
        $infraction->setDescription($description);
        $infraction->setInfractionDate($infractionDate);
        $infraction->setPenaltyPoints($penaltyPoints);
        $infraction->setFineAmount($fineAmount);
        $infraction->setDriver($driver);
        $infraction->setTeam($team);

        $errors = $this->validator->validate($infraction);
        if (count($errors) > 0) {
            $details = [];
            foreach ($errors as $error) {
                $details[] = $error->getPropertyPath() . ': ' . $error->getMessage();
            }
            throw new BusinessRuleException('Données d\'infraction invalides.', Response::HTTP_UNPROCESSABLE_ENTITY, $details);
        }

        // 7. Appliquer la perte de points et déclencher la suspension automatique si < 1 point
        $driverSuspended = false;
        if ($driver !== null && $penaltyPoints !== null) {
            $newPoints = max(0, $driver->getLicencePoints() - $penaltyPoints);
            $driver->setLicencePoints($newPoints);

            // [ORAL] Cœur de la consigne : "si le pilote possède moins de 1 point, il passe en statut 'suspendu'"
            if ($driver->getLicencePoints() < 1) {
                $driver->setStatus(Driver::STATUS_SUSPENDED);
                $driverSuspended = true;

                // On trace la suspension dans les logs applicatifs (Monolog) pour le suivi / debug
                $this->logger->info('Pilote automatiquement passé en statut suspendu suite à une infraction.', [
                    'driverId' => $driver->getId(),
                    'driverName' => $driver->getFirstName() . ' ' . $driver->getLastName(),
                    'remainingPoints' => $driver->getLicencePoints(),
                ]);
            }
        }

        // 8. Persister en une seule transaction Doctrine (infraction + éventuelle mise à jour du pilote)
        $this->entityManager->persist($infraction);
        $this->entityManager->flush();

        return [
            'infraction' => $infraction,
            'driverSuspended' => $driverSuspended,
        ];
    }
}
