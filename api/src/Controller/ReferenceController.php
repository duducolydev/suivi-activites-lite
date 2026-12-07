<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\ProjectRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Liste des projets, qui alimente les éditeurs de cellule et les filtres.
 * Les agents sont servis par UserController.
 */
#[Route('/api', name: 'api_')]
#[IsGranted('ROLE_USER')]
final class ReferenceController extends AbstractController
{
    #[Route('/projects', name: 'projects_index', methods: ['GET'])]
    public function projets(ProjectRepository $projets): JsonResponse
    {
        return new JsonResponse([
            'projets' => array_map(
                static fn ($projet): array => [
                    'id' => $projet->getId(),
                    'nom' => $projet->getNom(),
                ],
                $projets->findTriesParNom(),
            ),
        ]);
    }
}
