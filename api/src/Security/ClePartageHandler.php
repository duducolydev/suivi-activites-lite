<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\BadCredentialsException;
use Symfony\Component\Security\Core\User\InMemoryUser;
use Symfony\Component\Security\Http\AccessToken\AccessTokenHandlerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationFailureHandlerInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;

/**
 * Clé d'accès des applications tierces à /api/partage.
 *
 * Le porteur de la clé n'est pas un compte : il n'a que ROLE_PARTAGE, donc
 * aucun accès au reste de l'API. Sans clé configurée, tout est refusé.
 */
final class ClePartageHandler implements
    AccessTokenHandlerInterface,
    AuthenticationFailureHandlerInterface,
    AuthenticationEntryPointInterface
{
    public function __construct(
        #[\SensitiveParameter]
        #[Autowire(env: 'CLE_PARTAGE_AGENTS')]
        private readonly string $cle,
    ) {
    }

    public function getUserBadgeFrom(#[\SensitiveParameter] string $accessToken): UserBadge
    {
        if ('' === $this->cle || !hash_equals($this->cle, $accessToken)) {
            throw new BadCredentialsException();
        }

        return new UserBadge(
            'partage',
            static fn (): InMemoryUser => new InMemoryUser('partage', null, ['ROLE_PARTAGE']),
        );
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        return $this->refuser("Clé d'accès invalide.");
    }

    public function start(Request $request, ?AuthenticationException $authException = null): JsonResponse
    {
        return $this->refuser("Clé d'accès requise : en-tête « Authorization: Bearer <clé> ».");
    }

    private function refuser(string $message): JsonResponse
    {
        return new JsonResponse(
            ['message' => $message],
            Response::HTTP_UNAUTHORIZED,
            // « Basic » fait ouvrir au navigateur sa fenêtre de connexion.
            ['WWW-Authenticate' => ['Basic realm="Partage des agents", charset="UTF-8"', 'Bearer']],
        );
    }
}
