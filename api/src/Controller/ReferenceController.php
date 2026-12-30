<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Project;
use App\Repository\ProjectRepository;
use App\Service\ProjectService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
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
    public function __construct(private readonly EntityManagerInterface $em)
    {
    }

    #[Route('/projects', name: 'projects_index', methods: ['GET'])]
    public function projets(ProjectRepository $projets): JsonResponse
    {
        return new JsonResponse([
            'projets' => array_map(
                static fn (Project $projet): array => self::presenter($projet),
                $projets->findTriesParNom(),
            ),
        ]);
    }

    #[Route('/projects', name: 'projects_create', methods: ['POST'])]
    #[IsGranted('ROLE_GESTIONNAIRE', message: 'Seul un gestionnaire peut créer un projet.')]
    public function creer(Request $request, ProjectService $service): JsonResponse
    {
        $projet = $service->creer($this->charge($request)['nom'] ?? null);
        $this->em->flush();

        return new JsonResponse(
            ['projet' => self::presenter($projet)],
            Response::HTTP_CREATED,
        );
    }

    #[Route('/projects/{id}', name: 'projects_patch', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_GESTIONNAIRE', message: 'Seul un gestionnaire peut modifier un projet.')]
    public function modifier(Project $projet, Request $request, ProjectService $service): JsonResponse
    {
        $projet = $service->modifier($projet, $this->charge($request)['nom'] ?? null);
        $this->em->flush();

        return new JsonResponse(['projet' => self::presenter($projet)]);
    }

    #[Route('/projects/{id}', name: 'projects_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_GESTIONNAIRE', message: 'Seul un gestionnaire peut supprimer un projet.')]
    public function supprimer(Project $projet, ProjectService $service): JsonResponse
    {
        $service->supprimer($projet);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /** @return array{id: int|null, nom: string} */
    private static function presenter(Project $projet): array
    {
        return ['id' => $projet->getId(), 'nom' => $projet->getNom()];
    }

    /** @return array<string, mixed> */
    private function charge(Request $request): array
    {
        try {
            /** @var array<string, mixed> $charge */
            $charge = $request->toArray();
        } catch (\JsonException $erreur) {
            throw new BadRequestHttpException('Corps de requête JSON invalide.', $erreur);
        }

        return $charge;
    }
}
