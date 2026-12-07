<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationSuccessHandlerInterface;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * L'API ne redirige jamais : elle répond en JSON, y compris quand
 * l'authentification échoue ou manque.
 */
final class AuthenticationHandler implements
    AuthenticationSuccessHandlerInterface,
    AuthenticationFailureHandlerInterface,
    AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly UserPresenter $presenter,
    ) {
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token): JsonResponse
    {
        $utilisateur = $token->getUser();

        if (!$utilisateur instanceof User) {
            return new JsonResponse(['message' => 'Compte introuvable.'], Response::HTTP_UNAUTHORIZED);
        }

        return new JsonResponse($this->presenter->presenter($utilisateur));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        // Le message de l'exception est volontairement repris tel quel pour le
        // seul cas « compte désactivé » (UserChecker) ; sinon message neutre,
        // pour ne pas révéler si l'adresse existe.
        $message = $exception instanceof \Symfony\Component\Security\Core\Exception\CustomUserMessageAccountStatusException
            ? $exception->getMessageKey()
            : 'Adresse e-mail ou mot de passe incorrect.';

        return new JsonResponse(['message' => $message], Response::HTTP_UNAUTHORIZED);
    }

    public function start(Request $request, ?AuthenticationException $authException = null): JsonResponse
    {
        return new JsonResponse(
            ['message' => 'Authentification requise.'],
            Response::HTTP_UNAUTHORIZED,
        );
    }
}
