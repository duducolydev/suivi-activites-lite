<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Tout ce qui est servi sous /api répond en JSON, y compris les erreurs.
 *
 * Sans cela, une validation en échec renvoie la page HTML de debug quand le
 * client n'a pas envoyé d'en-tête Accept, et le front ne sait pas quoi en
 * faire. Les violations sont remontées champ par champ pour que la grille
 * puisse afficher le message sur la bonne cellule (§4.2).
 */
final class ApiExceptionSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly bool $debug,
    ) {
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function getSubscribedEvents(): array
    {
        // Priorité choisie avec soin : APRÈS le listener du pare-feu (qui
        // transforme une AccessDeniedException en 401 via l'entry point, ou en
        // AccessDeniedHttpException) et APRÈS la journalisation de Symfony
        // (priorité 0), que poser une réponse court-circuiterait ; mais AVANT
        // son rendu d'erreur (-128), qui produirait du HTML.
        return [KernelEvents::EXCEPTION => ['onKernelException', -64]];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $exception = $event->getThrowable();
        $statut = $exception instanceof HttpExceptionInterface
            ? $exception->getStatusCode()
            : Response::HTTP_INTERNAL_SERVER_ERROR;

        $charge = ['message' => $this->message($exception, $statut)];

        $violations = $this->violations($exception);

        if ([] !== $violations) {
            $charge['violations'] = $violations;
            // Le front met en avant le premier champ fautif.
            $charge['champ'] = $violations[0]['propertyPath'];
        }

        if ($this->debug && Response::HTTP_INTERNAL_SERVER_ERROR === $statut) {
            $charge['exception'] = $exception::class;
            $charge['trace'] = $exception->getFile().':'.$exception->getLine();
        }

        $reponse = new JsonResponse($charge, $statut);

        if ($exception instanceof HttpExceptionInterface) {
            $reponse->headers->add($exception->getHeaders());
        }

        $event->setResponse($reponse);
    }

    private function message(\Throwable $exception, int $statut): string
    {
        if ([] !== $this->violations($exception)) {
            return 'Les données saisies ne sont pas valides.';
        }

        if ($exception instanceof HttpExceptionInterface) {
            return '' !== $exception->getMessage()
                ? $exception->getMessage()
                : self::messageStandard($statut);
        }

        // En production, aucune fuite de détail technique.
        return $this->debug ? $exception->getMessage() : self::messageStandard($statut);
    }

    private static function messageStandard(int $statut): string
    {
        return match ($statut) {
            Response::HTTP_UNAUTHORIZED => 'Authentification requise.',
            Response::HTTP_FORBIDDEN => "Vous n'avez pas le droit de faire cette modification.",
            Response::HTTP_NOT_FOUND => 'Ressource introuvable.',
            Response::HTTP_METHOD_NOT_ALLOWED => 'Méthode non autorisée.',
            Response::HTTP_UNPROCESSABLE_ENTITY => 'Les données saisies ne sont pas valides.',
            default => 'Une erreur est survenue. Réessayez.',
        };
    }

    /**
     * #[MapRequestPayload] enveloppe l'échec de validation dans une
     * HttpException dont la cause est une ValidationFailedException.
     *
     * @return list<array{propertyPath: string, title: string}>
     */
    private function violations(\Throwable $exception): array
    {
        $cause = $exception;

        while (null !== $cause) {
            if ($cause instanceof ValidationFailedException) {
                $violations = [];

                foreach ($cause->getViolations() as $violation) {
                    $violations[] = [
                        'propertyPath' => $violation->getPropertyPath(),
                        'title' => (string) $violation->getMessage(),
                    ];
                }

                return $violations;
            }

            $cause = $cause->getPrevious();
        }

        return [];
    }
}
