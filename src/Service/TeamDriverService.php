<?php

namespace App\Service;

use App\Entity\Driver;
use App\Entity\Team;
use App\Exception\BusinessRuleException;
use App\Repository\DriverRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Service métier chargé de la modification des pilotes d'une écurie.
 *
 * [ORAL - Règles métier vérifiées par ce service]
 * 1. Une écurie ne peut JAMAIS avoir plus de 3 pilotes (`Team::MAX_DRIVERS = 3`).
 * 2. Une écurie ne peut JAMAIS avoir plus de 2 pilotes titulaires (`Team::MAX_STARTERS = 2`).
 * 3. Un pilote ne peut courir que pour une seule écurie et ne peut JAMAIS être sans écurie.
 * 4. Les champs d'un pilote (prénom 3..50, nom 3..150, rôle titulaire/reserviste, date) sont validés via ValidatorInterface.
 */
class TeamDriverService
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly DriverRepository $driverRepository,
        private readonly ValidatorInterface $validator
    ) {
    }

    /**
     * Met à jour les pilotes d'une écurie (modification d'infos/rôles, transfert depuis une autre écurie ou ajout).
     *
     * Format JSON attendu :
     * {
     *   "drivers": [
     *     { "id": 1, "role": "titulaire", "firstName": "Charles", "lastName": "Leclerc" },
     *     { "id": 2, "role": "reserviste" },
     *     { "id": 3, "role": "titulaire" }
     *   ]
     * }
     * Ou création d'un nouveau pilote dans l'écurie si elle compte moins de 3 pilotes (sans champ "id").
     *
     * @param array<string, mixed> $payload
     */
    public function updateTeamDrivers(Team $team, array $payload): Team
    {
        if (!isset($payload['drivers']) || !is_array($payload['drivers']) || count($payload['drivers']) === 0) {
            throw new BusinessRuleException(
                'Le champ "drivers" est obligatoire et doit contenir un tableau non vide de pilotes.',
                Response::HTTP_BAD_REQUEST
            );
        }

        $driversInput = $payload['drivers'];

        // [ORAL] Contrôle immédiat sur le payload : impossible d'envoyer plus de 3 pilotes
        if (count($driversInput) > Team::MAX_DRIVERS) {
            throw new BusinessRuleException(
                sprintf('Une écurie ne peut pas avoir plus de %d pilotes.', Team::MAX_DRIVERS),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        // On vérifie qu'il n'y a pas d'ID en double dans le JSON
        $seenIds = [];
        $updatedDrivers = [];

        foreach ($driversInput as $index => $item) {
            if (!is_array($item)) {
                throw new BusinessRuleException(
                    sprintf('L\'élément drivers[%d] doit être un objet JSON.', $index),
                    Response::HTTP_BAD_REQUEST
                );
            }

            if (isset($item['id'])) {
                if (!is_int($item['id']) || $item['id'] <= 0) {
                    throw new BusinessRuleException(
                        sprintf('drivers[%d].id doit être un entier positif.', $index),
                        Response::HTTP_BAD_REQUEST
                    );
                }

                if (in_array($item['id'], $seenIds, true)) {
                    throw new BusinessRuleException(
                        sprintf('Le pilote id=%d est présent plusieurs fois dans la requête.', $item['id']),
                        Response::HTTP_BAD_REQUEST
                    );
                }
                $seenIds[] = $item['id'];

                $driver = $this->driverRepository->find($item['id']);
                if (!$driver) {
                    throw new BusinessRuleException(
                        sprintf('Aucun pilote trouvé avec l\'identifiant %d.', $item['id']),
                        Response::HTTP_NOT_FOUND
                    );
                }

                // Transfert éventuel depuis une autre écurie : le pilote reste toujours rattaché à une écurie
                if ($driver->getTeam() !== $team) {
                    $oldTeam = $driver->getTeam();
                    if ($oldTeam !== null) {
                        $oldTeam->removeDriver($driver);
                    }
                    $team->addDriver($driver);
                }
            } else {
                // Création d'un nouveau pilote directement rattaché à cette écurie
                $driver = new Driver();
                $driver->setLicencePoints(Driver::DEFAULT_LICENCE_POINTS);
                $driver->setStatus(Driver::STATUS_ACTIVE);
                $team->addDriver($driver);
                $this->entityManager->persist($driver);
            }

            // Mise à jour des champs fournis
            if (isset($item['firstName'])) {
                if (!is_string($item['firstName'])) {
                    throw new BusinessRuleException(sprintf('drivers[%d].firstName doit être une chaîne.', $index), Response::HTTP_BAD_REQUEST);
                }
                $driver->setFirstName(trim($item['firstName']));
            }

            if (isset($item['lastName'])) {
                if (!is_string($item['lastName'])) {
                    throw new BusinessRuleException(sprintf('drivers[%d].lastName doit être une chaîne.', $index), Response::HTTP_BAD_REQUEST);
                }
                $driver->setLastName(trim($item['lastName']));
            }

            if (isset($item['role'])) {
                if (!is_string($item['role'])) {
                    throw new BusinessRuleException(sprintf('drivers[%d].role doit être une chaîne.', $index), Response::HTTP_BAD_REQUEST);
                }
                $driver->setRole(trim($item['role']));
            }

            if (isset($item['f1StartDate'])) {
                if (!is_string($item['f1StartDate'])) {
                    throw new BusinessRuleException(sprintf('drivers[%d].f1StartDate doit être une date (YYYY-MM-DD).', $index), Response::HTTP_BAD_REQUEST);
                }
                try {
                    $driver->setF1StartDate(new \DateTimeImmutable($item['f1StartDate']));
                } catch (\Exception) {
                    throw new BusinessRuleException(sprintf('Format de date invalide pour drivers[%d].f1StartDate.', $index), Response::HTTP_BAD_REQUEST);
                }
            }

            // Validation Symfony sur chaque entité Driver (longueurs 3..50, 3..150, rôle valide, etc.)
            $errors = $this->validator->validate($driver);
            if (count($errors) > 0) {
                $details = [];
                foreach ($errors as $error) {
                    $details[] = sprintf('drivers[%d].%s: %s', $index, $error->getPropertyPath(), $error->getMessage());
                }
                throw new BusinessRuleException('Données de pilote invalides.', Response::HTTP_UNPROCESSABLE_ENTITY, $details);
            }

            $updatedDrivers[] = $driver;
        }

        // [ORAL - Vérification finale sur l'état complet de l'écurie AVANT le flush()]
        // Comme rien n'a encore été envoyé en base (`flush()` pas encore appelé),
        // si une règle métier échoue ici, aucune modification partielle n'est enregistrée !
        if ($team->getDrivers()->count() > Team::MAX_DRIVERS) {
            throw new BusinessRuleException(
                sprintf(
                    'Impossible de dépasser %d pilotes dans l\'écurie "%s" (total après modification : %d).',
                    Team::MAX_DRIVERS,
                    (string) $team->getName(),
                    $team->getDrivers()->count()
                ),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        if ($team->countStarters() > Team::MAX_STARTERS) {
            throw new BusinessRuleException(
                sprintf(
                    'Une écurie ne peut avoir que %d pilotes titulaires maximum (total après modification : %d).',
                    Team::MAX_STARTERS,
                    $team->countStarters()
                ),
                Response::HTTP_UNPROCESSABLE_ENTITY
            );
        }

        $this->entityManager->flush();

        return $team;
    }
}
