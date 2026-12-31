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
                self::presenter(...),
                $utilisateurs->findActifsTriesParNom(),
            ),
        ]);
    }

    #[Route('/agents/{matricule}', name: 'agent', methods: ['GET'])]
    public function agent(string $matricule, UserRepository $utilisateurs): JsonResponse
    {
        $agent = $utilisateurs->findActifParMatricule($matricule)
            ?? throw $this->createNotFoundException('Aucun agent actif ne porte ce matricule.');

        return new JsonResponse(['agent' => self::presenter($agent)]);
    }

    /** @return array{matricule: string|null, nom: string, prenom: string} */
    private static function presenter(User $agent): array
    {
        return [
            'matricule' => $agent->getMatricule(),
            'nom' => $agent->getNom(),
            'prenom' => $agent->getPrenom(),
        ];
    }
}
