<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Données ouvertes aux applications tierces, en lecture seule et sur clé.
 *
 * Volontairement distinct de UserController : ni e-mail, ni rôle, ni état du
 * compte ne doivent sortir d'ici si la page Agents gagne des champs.
 */
#[Route('/api/partage', name: 'api_partage_')]
#[IsGranted('ROLE_PARTAGE')]
final class PartageController extends AbstractController
{
    #[Route('/agents', name: 'agents', methods: ['GET'])]
    public function agents(UserRepository $utilisateurs): JsonResponse
    {
        return new JsonResponse([
            'agents' => array_map(
                static fn (User $agent): array => [
                    'matricule' => $agent->getMatricule(),
                    'nom' => $agent->getNom(),
                    'prenom' => $agent->getPrenom(),
                ],
                $utilisateurs->findActifsTriesParNom(),
            ),
        ]);
    }
}
