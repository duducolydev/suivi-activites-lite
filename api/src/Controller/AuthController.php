<?php

declare(strict_types=1);

namespace App\Controller;

use App\Dto\ChangePasswordRequest;
use App\Entity\User;
use App\Security\UserPresenter;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

#[Route('/api', name: 'api_')]
final class AuthController extends AbstractController
{
    public function __construct(
        private readonly UserPresenter $presenter,
    ) {
    }

    /**
     * Interceptée par l'authenticator json_login : ce corps n'est jamais
     * exécuté. La route doit exister pour que check_path la résolve.
     */
    #[Route('/auth/login', name: 'auth_login', methods: ['POST'])]
    public function login(): JsonResponse
    {
        return new JsonResponse(['message' => 'Authentification requise.'], Response::HTTP_UNAUTHORIZED);
    }

    /** Interceptée par le listener de logout du pare-feu. */
    #[Route('/auth/logout', name: 'auth_logout', methods: ['POST'])]
    public function logout(): never
    {
        throw new \LogicException('Cette route est gérée par le pare-feu Symfony.');
    }

    #[Route('/me', name: 'me', methods: ['GET'])]
    public function me(#[CurrentUser] User $user): JsonResponse
    {
        return new JsonResponse($this->presenter->presenter($user));
    }

    /**
     * Changement du mot de passe provisoire. Seule route accessible tant que
     * must_change_password est vrai (voir MustChangePasswordSubscriber).
     */
    #[Route('/auth/change-password', name: 'auth_change_password', methods: ['POST'])]
    public function changePassword(
        #[MapRequestPayload] ChangePasswordRequest $payload,
        #[CurrentUser] User $user,
        UserPasswordHasherInterface $hasher,
        EntityManagerInterface $em,
    ): JsonResponse {
        if (!$hasher->isPasswordValid($user, $payload->motDePasseActuel)) {
            return new JsonResponse(
                ['message' => 'Le mot de passe actuel est incorrect.', 'champ' => 'motDePasseActuel'],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        if ($hasher->isPasswordValid($user, $payload->nouveauMotDePasse)) {
            return new JsonResponse(
                ['message' => 'Le nouveau mot de passe doit être différent de l\'actuel.', 'champ' => 'nouveauMotDePasse'],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $user
            ->setPassword($hasher->hashPassword($user, $payload->nouveauMotDePasse))
            ->setMustChangePassword(false);

        $em->flush();

        return new JsonResponse($this->presenter->presenter($user));
    }
}
