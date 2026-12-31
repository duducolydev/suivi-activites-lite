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
 * Volontairement distinct de UserController : ni e-mail, ni rôle ne doivent
 * sortir d'ici, même si la page Agents gagne des champs. Les agents désactivés
 * sont inclus : c'est le champ « statut » qui les distingue.
 */
#[Route('/api/partage', name: 'api_partage_')]
#[IsGranted('ROLE_PARTAGE')]
final class PartageController extends AbstractController
{
    #[Route('/agents', name: 'agents', methods: ['GET'])]
    public function agents(UserRepository $utilisateurs): JsonResponse
    {
        return self::repondre([
            'agents' => array_map(
                self::presenter(...),
                $utilisateurs->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC']),
            ),
        ]);
    }

    #[Route('/agents/{matricule}', name: 'agent', methods: ['GET'])]
    public function agent(string $matricule, UserRepository $utilisateurs): JsonResponse
    {
        $agent = $utilisateurs->findOneParMatricule($matricule)
            ?? throw $this->createNotFoundException('Aucun agent ne porte ce matricule.');

        return self::repondre(['agent' => self::presenter($agent)]);
    }

    /**
     * Accents en clair : la réponse se lit aussi dans un navigateur.
     *
     * @param array<string, mixed> $charge
     */
    private static function repondre(array $charge): JsonResponse
    {
        $reponse = new JsonResponse();
        $reponse->setEncodingOptions($reponse->getEncodingOptions() | \JSON_UNESCAPED_UNICODE);

        return $reponse->setData($charge);
    }

    /** @return array{matricule: string|null, nom: string, prenom: string, statut: string} */
    private static function presenter(User $agent): array
    {
        return [
            'matricule' => $agent->getMatricule(),
            'nom' => $agent->getNom(),
            'prenom' => $agent->getPrenom(),
            'statut' => $agent->isActif() ? 'actif' : 'inactif',
        ];
    }
}
