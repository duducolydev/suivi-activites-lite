<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Activity;
use App\Entity\ActivityLog;
use App\Repository\ActivityLogRepository;
use App\Repository\ActivityRepository;
use App\Security\Voter\ActivityVoter;
use App\Serializer\ActivityPresenter;
use App\Service\ActivityPatcher;
use App\Service\ActivityService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

#[Route('/api/activities', name: 'api_activities_')]
#[IsGranted('ROLE_USER')]
final class ActivityController extends AbstractController
{
    public function __construct(
        private readonly ActivityRepository $activites,
        private readonly ActivityPresenter $presenter,
        private readonly ActivityPatcher $patcher,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * Une seule requête renvoie tout ce dont la grille a besoin (§11).
     * Le filtrage se fait côté client : ~160 lignes actives.
     */
    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $archivees = $request->query->getBoolean('archived');
        $activites = $this->activites->findPourGrille($archivees);

        return new JsonResponse([
            'activites' => $this->presenter->presenterPlusieurs($activites),
            'compteurs' => [
                'actives' => $this->activites->compterActives(),
                'archivees' => $this->activites->compterArchivees(),
            ],
        ]);
    }

    /**
     * PATCH partiel : un ou plusieurs champs, droits vérifiés champ par champ.
     * La grille l'appelle à chaque cellule validée (§4.2).
     */
    #[Route('/{id}', name: 'patch', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    public function patch(Activity $activite, Request $request): JsonResponse
    {
        $this->denyAccessUnlessGranted(ActivityVoter::VOIR, $activite);

        $modifies = $this->patcher->appliquer($activite, $this->charge($request));
        $this->em->flush();

        return new JsonResponse([
            'activite' => $this->presenter->presenter($activite),
            'champsModifies' => $modifies,
        ]);
    }

    #[Route('/{id}', name: 'show', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function show(Activity $activite): JsonResponse
    {
        $this->denyAccessUnlessGranted(ActivityVoter::VOIR, $activite);

        return new JsonResponse(['activite' => $this->presenter->presenter($activite)]);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_GESTIONNAIRE', message: 'Seul un gestionnaire peut créer une activité.')]
    public function creer(Request $request, ActivityService $service): JsonResponse
    {
        $activite = $service->creer($this->charge($request));
        $this->em->flush();

        return new JsonResponse(
            ['activite' => $this->presenter->presenter($activite)],
            Response::HTTP_CREATED,
        );
    }

    /**
     * Archivage en lot : une activité, une sélection, ou toutes les terminées
     * affichées (§7). Le front envoie la liste des identifiants.
     */
    #[Route('/archive', name: 'archive', methods: ['POST'])]
    #[IsGranted('ROLE_GESTIONNAIRE', message: 'Seul un gestionnaire peut archiver.')]
    public function archiver(Request $request, ActivityService $service): JsonResponse
    {
        $archivees = $service->archiver($this->identifiants($request));
        $this->em->flush();

        return new JsonResponse([
            'nombre' => \count($archivees),
            'ids' => array_map(static fn (Activity $a): ?int => $a->getId(), $archivees),
        ]);
    }

    #[Route('/restore', name: 'restore', methods: ['POST'])]
    #[IsGranted('ROLE_GESTIONNAIRE', message: 'Seul un gestionnaire peut restaurer.')]
    public function restaurer(Request $request, ActivityService $service): JsonResponse
    {
        $restaurees = $service->restaurer($this->identifiants($request));
        $this->em->flush();

        return new JsonResponse([
            'nombre' => \count($restaurees),
            'ids' => array_map(static fn (Activity $a): ?int => $a->getId(), $restaurees),
        ]);
    }

    #[Route('/{id}', name: 'delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    public function supprimer(Activity $activite, ActivityService $service): JsonResponse
    {
        $this->denyAccessUnlessGranted(ActivityVoter::SUPPRIMER, $activite);

        $service->supprimer($activite);
        $this->em->flush();

        return new JsonResponse(null, Response::HTTP_NO_CONTENT);
    }

    /** Historique des modifications d'une activité (§8). */
    #[Route('/{id}/logs', name: 'logs', methods: ['GET'], requirements: ['id' => '\d+'])]
    public function journal(Activity $activite, ActivityLogRepository $journaux): JsonResponse
    {
        $this->denyAccessUnlessGranted(ActivityVoter::VOIR, $activite);

        return new JsonResponse([
            'lignes' => array_map(
                static fn (ActivityLog $ligne): array => [
                    'id' => $ligne->getId(),
                    'champ' => $ligne->getChamp(),
                    'ancienneValeur' => $ligne->getAncienneValeur(),
                    'nouvelleValeur' => $ligne->getNouvelleValeur(),
                    'par' => $ligne->getUser()?->getNomComplet(),
                    'le' => $ligne->getCreatedAt()->format(\DATE_ATOM),
                ],
                $journaux->findPourActivite($activite),
            ),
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

    /** @return list<int> */
    private function identifiants(Request $request): array
    {
        $charge = $this->charge($request);
        $bruts = $charge['ids'] ?? null;

        if (!\is_array($bruts)) {
            throw new BadRequestHttpException('Une liste « ids » est attendue.');
        }

        $identifiants = [];

        foreach ($bruts as $brut) {
            if (!is_numeric($brut)) {
                throw new BadRequestHttpException('Identifiant d\'activité invalide.');
            }

            $identifiants[] = (int) $brut;
        }

        return $identifiants;
    }
}
