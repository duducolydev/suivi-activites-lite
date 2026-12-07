<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\UserService;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Page Agents (§9).
 *
 * La lecture est ouverte à tous — la grille a besoin de la liste pour ses
 * filtres et ses éditeurs — mais toute écriture est réservée au gestionnaire.
 */
#[Route('/api/users', name: 'api_users_')]
#[IsGranted('ROLE_USER')]
final class UserController extends AbstractController
{
    public function __construct(
        private readonly UserRepository $utilisateurs,
        private readonly UserService $service,
        private readonly EntityManagerInterface $em,
    ) {
    }

    #[Route('', name: 'index', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        // Les comptes désactivés n'ont pas à encombrer les listes de la
        // grille, mais la page Agents doit les voir.
        $tous = $request->query->getBoolean('tous');

        $agents = $tous
            ? $this->utilisateurs->findBy([], ['nom' => 'ASC', 'prenom' => 'ASC'])
            : $this->utilisateurs->findActifsTriesParNom();

        return new JsonResponse([
            'agents' => array_map($this->presenter(...), $agents),
        ]);
    }

    #[Route('', name: 'create', methods: ['POST'])]
    #[IsGranted('ROLE_GESTIONNAIRE', message: 'Seul un gestionnaire peut créer un compte.')]
    public function creer(Request $request): JsonResponse
    {
        ['utilisateur' => $utilisateur, 'motDePasseProvisoire' => $provisoire] =
            $this->service->creer($this->charge($request));

        $this->em->flush();

        return new JsonResponse([
            'agent' => $this->presenter($utilisateur),
            // Affiché une seule fois : il n'est jamais stocké en clair.
            'motDePasseProvisoire' => $provisoire,
        ], Response::HTTP_CREATED);
    }

    #[Route('/{id}', name: 'patch', methods: ['PATCH'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_GESTIONNAIRE', message: 'Seul un gestionnaire peut modifier un compte.')]
    public function modifier(User $utilisateur, Request $request): JsonResponse
    {
        $this->service->modifier($utilisateur, $this->charge($request));
        $this->em->flush();

        return new JsonResponse(['agent' => $this->presenter($utilisateur)]);
    }

    /**
     * Supprime définitivement un compte.
     *
     * Sans `?force=1`, refuse (409) tout compte ayant laissé des traces et
     * dit lesquelles : l'interface peut alors proposer la désactivation, ou
     * une confirmation en connaissance de cause.
     */
    #[Route('/{id}', name: 'delete', methods: ['DELETE'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_GESTIONNAIRE', message: 'Seul un gestionnaire peut supprimer un compte.')]
    public function supprimer(User $utilisateur, Request $request): JsonResponse
    {
        $nomComplet = $utilisateur->getNomComplet();
        $traces = $this->service->supprimer(
            $utilisateur,
            $request->query->getBoolean('force'),
        );

        $this->em->flush();

        return new JsonResponse(['supprime' => $nomComplet, 'tracesEffacees' => $traces]);
    }

    /** Ce qu'une suppression effacerait, sans rien supprimer. */
    #[Route('/{id}/traces', name: 'traces', methods: ['GET'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_GESTIONNAIRE')]
    public function traces(User $utilisateur): JsonResponse
    {
        return new JsonResponse(['traces' => $this->service->traces($utilisateur)]);
    }

    #[Route('/{id}/reset-password', name: 'reset_password', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted('ROLE_GESTIONNAIRE', message: 'Seul un gestionnaire peut réinitialiser un mot de passe.')]
    public function reinitialiser(User $utilisateur): JsonResponse
    {
        $provisoire = $this->service->reinitialiserMotDePasse($utilisateur);
        $this->em->flush();

        return new JsonResponse([
            'agent' => $this->presenter($utilisateur),
            'motDePasseProvisoire' => $provisoire,
        ]);
    }

    /** @return array<string, mixed> */
    private function presenter(User $agent): array
    {
        return [
            'id' => $agent->getId(),
            'nom' => $agent->getNom(),
            'prenom' => $agent->getPrenom(),
            'nomComplet' => $agent->getNomComplet(),
            'email' => $agent->getEmail(),
            'matricule' => $agent->getMatricule(),
            'fonction' => $agent->getFonction(),
            'role' => $agent->getRole()->value,
            'actif' => $agent->isActif(),
            'aVerifier' => $agent->isAVerifier(),
            'mustChangePassword' => $agent->isMustChangePassword(),
        ];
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
