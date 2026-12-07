<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Activity;
use App\Entity\Task;
use App\Security\Voter\ActivityVoter;
use App\Serializer\ActivityPresenter;
use App\Serializer\TaskPresenter;
use App\Service\TaskService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Tâches d'une activité (§5 et §11).
 *
 * Chaque réponse renvoie aussi l'activité recalculée : l'avancement dépend
 * des tâches, le front n'a donc pas à le deviner ni à relancer un appel.
 */
#[Route('/api', name: 'api_')]
#[IsGranted('ROLE_USER')]
final class TaskController extends AbstractController
{
    public function __construct(
        private readonly TaskService $service,
        private readonly TaskPresenter $presenterTache,
        private readonly ActivityPresenter $presenterActivite,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('/activities/{id}/tasks', name: 'tasks_index', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function index(Activity $activite): JsonResponse
    {
        $this->denyAccessUnlessGranted(ActivityVoter::VOIR, $activite);

        return new JsonResponse([
            'taches' => $this->presenterTache->presenterPlusieurs($activite->getTasks()),
        ]);
    }

    #[Route('/activities/{id}/tasks', name: 'tasks_create', methods: ['POST'], requirements: ['id' => '\d+'])]
    public function creer(Activity $activite, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(ActivityVoter::GERER_TACHES, $activite);

        $tache = $this->service->creer($activite, $this->charge($request));
        $this->em->flush();

        return new JsonResponse([
            'tache' => $this->presenterTache->presenter($tache),
            'activite' => $this->presenterActivite->presenter($activite),
        ], Response::HTTP_CREATED);
    }

    #[Route('/tasks/{id}', name: 'tasks_patch', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function modifier(Task $tache, Request $request): JsonResponse
    {
        $activite = $tache->getActivity();
        \assert($activite instanceof Activity);

        $this->denyAccessUnlessGranted(ActivityVoter::GERER_TACHES, $activite);

        $this->service->modifier($tache, $this->charge($request));
        $this->em->flush();

        return new JsonResponse([
            'tache' => $this->presenterTache->presenter($tache),
            'activite' => $this->presenterActivite->presenter($activite),
        ]);
    }

    #[Route('/tasks/{id}', name: 'tasks_delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function supprimer(Task $tache): JsonResponse
    {
        $activite = $tache->getActivity();
        \assert($activite instanceof Activity);

        $this->denyAccessUnlessGranted(ActivityVoter::GERER_TACHES, $activite);

        $this->service->supprimer($tache);
        $this->em->flush();

        return new JsonResponse([
            'activite' => $this->presenterActivite->presenter($activite),
        ]);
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
