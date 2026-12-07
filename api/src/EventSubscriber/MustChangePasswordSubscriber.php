<?php

declare(strict_types=1);

namespace App\EventSubscriber;

use App\Entity\User;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Mot de passe provisoire à changer à la première connexion (§3).
 *
 * Tant que must_change_password est vrai, seules les routes d'authentification
 * répondent : tout le reste de l'API renvoie un 403 que le front traduit par
 * l'écran de changement de mot de passe.
 */
final class MustChangePasswordSubscriber implements EventSubscriberInterface
{
    /** Routes accessibles avec un mot de passe provisoire. */
    private const ROUTES_AUTORISEES = [
        'api_auth_login',
        'api_auth_logout',
        'api_auth_change_password',
        'api_me',
    ];

    public function __construct(
        private readonly Security $security,
    ) {
    }

    /** @return array<string, array{0: string, 1: int}> */
    public static function getSubscribedEvents(): array
    {
        // Après le pare-feu (priorité 8), pour disposer de l'utilisateur.
        return [KernelEvents::REQUEST => ['onKernelRequest', 4]];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $requete = $event->getRequest();
        $route = (string) $requete->attributes->get('_route');

        if (!str_starts_with($route, 'api_') || \in_array($route, self::ROUTES_AUTORISEES, true)) {
            return;
        }

        $utilisateur = $this->security->getUser();

        if (!$utilisateur instanceof User || !$utilisateur->isMustChangePassword()) {
            return;
        }

        $event->setResponse(new JsonResponse([
            'message' => 'Vous devez changer votre mot de passe provisoire avant de continuer.',
            'code' => 'MOT_DE_PASSE_A_CHANGER',
        ], Response::HTTP_FORBIDDEN));
    }
}
