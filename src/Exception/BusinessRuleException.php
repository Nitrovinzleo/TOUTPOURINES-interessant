<?php

namespace App\Exception;

/**
 * Exception métier dédiée aux violations de règles F1 (400, 404, 409, 422).
 *
 * [ORAL - Pourquoi créer une exception métier plutôt que de renvoyer directement une Response depuis un Service ?]
 * Un Service métier doit rester indépendant de la couche HTTP (principe de séparation des responsabilités / SRP).
 * Quand une règle métier échoue (ex: plus de 3 pilotes, > 12 points d'infraction), le Service lève cette exception
 * avec le code HTTP adapté, et le Contrôleur la traduit proprement en JsonResponse sans jamais exposer d'erreur système.
 */
class BusinessRuleException extends \DomainException
{
    /**
     * @param list<string> $details Détails de validation optionnels (sans aucune info technique sensible)
     */
    public function __construct(
        string $message,
        private readonly int $statusCode = 422,
        private readonly array $details = []
    ) {
        parent::__construct($message);
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * @return list<string>
     */
    public function getDetails(): array
    {
        return $this->details;
    }
}
