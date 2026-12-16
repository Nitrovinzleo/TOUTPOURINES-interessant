<?php

namespace App\EventSubscriber;

use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Garantit que TOUTES les erreurs sous /api/* (403, 404, 405, 500...) renvoient du JSON propre
 * sans jamais fuiter de stacktrace ou d'informations techniques sensibles.
 *
 * [ORAL - Pourquoi ajouter un EventSubscriber sur KernelEvents::EXCEPTION ?]
 * Consignes du cadre technique :
 * - "tous vos transferts de données seront en JSON"
 * - "mettre les codes HTTP correspondants y compris en cas d'erreurs"
 * - "veillez à ne pas renvoyer d'infos sensibles sur l'API, utilisez les logs"
 * Sans ce subscriber, une route inexistante (404), une mauvaise méthode HTTP (405) ou un refus
 * de rôle ROLE_ADMIN (403) renverrait une page HTML Symfony en environnement dev.
 */
class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly LoggerInterface $logger
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['onKernelException', 0],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $request = $event->getRequest();

        // Ne s'applique qu'aux routes de l'API
        if (!str_starts_with($request->getPathInfo(), '/api')) {
            return;
        }

        $exception = $event->getThrowable();

        if ($exception instanceof AccessDeniedException) {
            $event->setResponse(new JsonResponse(
                ['error' => 'Accès refusé : droits insuffisants pour cette action.'],
                Response::HTTP_FORBIDDEN
            ));

            return;
        }

        if ($exception instanceof HttpExceptionInterface) {
            $statusCode = $exception->getStatusCode();
            $message = match ($statusCode) {
                Response::HTTP_UNAUTHORIZED => 'Authentification requise ou token JWT invalide.',
                Response::HTTP_FORBIDDEN => 'Accès refusé : droits insuffisants pour cette action.',
                Response::HTTP_NOT_FOUND => 'Ressource ou route introuvable.',
                Response::HTTP_METHOD_NOT_ALLOWED => 'Méthode HTTP non autorisée pour cette route.',
                default => 'Requête invalide.',
            };

            $event->setResponse(new JsonResponse(['error' => $message], $statusCode));

            return;
        }

        // Toute autre erreur imprévue -> loguée dans var/log et réponse 500 générique sans fuite d'info
        $this->logger->error('Exception non interceptée sur l\'API.', [
            'path' => $request->getPathInfo(),
            'method' => $request->getMethod(),
            'exception' => $exception::class,
            'message' => $exception->getMessage(),
        ]);

        $event->setResponse(new JsonResponse(
            ['error' => 'Une erreur interne est survenue.'],
            Response::HTTP_INTERNAL_SERVER_ERROR
        ));
    }
}
