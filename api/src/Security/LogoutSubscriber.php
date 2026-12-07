<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Http\Event\LogoutEvent;

/**
 * La déconnexion répond en JSON, pas par une redirection.
 *
 * Par défaut, le pare-feu renvoie une 302 vers « / ». Le navigateur la suit,
 * reçoit la page HTML de l'application, et le client échoue en tentant de la
 * lire comme du JSON : le bouton « Se déconnecter » paraît alors sans effet,
 * alors que la session est bel et bien fermée.
 */
final class LogoutSubscriber implements EventSubscriberInterface
{
    /** @return array<string, string> */
    public static function getSubscribedEvents(): array
    {
        return [LogoutEvent::class => 'onLogout'];
    }

    public function onLogout(LogoutEvent $event): void
    {
        if (!str_starts_with($event->getRequest()->getPathInfo(), '/api')) {
            return;
        }

        $event->setResponse(new JsonResponse(null, Response::HTTP_NO_CONTENT));
    }
}
