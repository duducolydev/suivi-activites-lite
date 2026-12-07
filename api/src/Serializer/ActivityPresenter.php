<?php

declare(strict_types=1);

namespace App\Serializer;

use App\Entity\Activity;
use App\Entity\User;
use App\Enum\ChampActivite;
use App\Security\Voter\ActivityVoter;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Charge utile d'une activité pour la grille (§11).
 *
 * Elle embarque la carte `droits` : le front n'a aucune règle métier à
 * reproduire, il grise les cellules dont le droit est faux (§3). Les droits
 * restent évidemment vérifiés au PATCH.
 */
final class ActivityPresenter
{
    public function __construct(
        private readonly Security $security,
        private readonly TaskPresenter $presenterTache,
    ) {
    }

    /**
     * @param list<Activity> $activites
     *
     * @return list<array<string, mixed>>
     */
    public function presenterPlusieurs(array $activites): array
    {
        $maintenant = new \DateTimeImmutable();

        return array_map(fn (Activity $a): array => $this->presenter($a, $maintenant), $activites);
    }

    /** @return array<string, mixed> */
    public function presenter(Activity $activite, ?\DateTimeImmutable $maintenant = null): array
    {
        return [
            'id' => $activite->getId(),
            'projetId' => $activite->getProject()?->getId(),
            'projet' => $activite->getProject()?->getNom(),
            'intitule' => $activite->getIntitule(),
            'dateDebut' => $this->date($activite->getDateDebut()),
            'dateFin' => $this->date($activite->getDateFin()),
            'echeance' => $this->date($activite->getEcheance()),
            'statut' => $activite->getStatut()->value,
            'avancement' => $activite->avancementPiloteParLesTaches()
                ? $activite->avancementCalcule()
                : $activite->getAvancement(),
            'avancementCalcule' => $activite->avancementPiloteParLesTaches(),
            'motif' => $activite->getMotif(),
            'observations' => $activite->getObservations(),
            'superviseur' => $activite->getSuperviseur(),
            'responsables' => $this->agents($activite->getResponsables()),
            'appuis' => $this->agents($activite->getAppuis()),
            'nbTaches' => $activite->getTasks()->count(),
            'nbTachesFaites' => $activite->nombreTachesFaites(),
            // Les tâches voyagent avec la grille : elles sont peu nombreuses
            // et cela évite un appel par activité dépliée.
            'taches' => $this->presenterTache->presenterPlusieurs($activite->getTasks()),
            'peutGererTaches' => $this->security->isGranted(ActivityVoter::GERER_TACHES, $activite),
            // Agents à qui une tâche peut être confiée (§5).
            'agentsAssignables' => $this->agents([
                ...$activite->getResponsables(),
                ...$activite->getAppuis(),
            ]),
            'enRetard' => $activite->estEnRetard($maintenant),
            'archivee' => $activite->estArchivee(),
            'sourceImport' => $activite->getSourceImport(),
            'responsableBrut' => $activite->getResponsableBrut(),
            'misAJourLe' => $activite->getUpdatedAt()?->format(\DATE_ATOM),
            'misAJourPar' => $activite->getUpdatedBy()?->getNomComplet(),
            'mienne' => $this->estMienne($activite),
            'droits' => $this->droits($activite),
        ];
    }

    /**
     * @param list<User> $agents
     *
     * @return list<array{id: int|null, nomComplet: string}>
     */
    private function agents(array $agents): array
    {
        $presentes = array_map(
            static fn (User $u): array => ['id' => $u->getId(), 'nomComplet' => $u->getNomComplet()],
            $agents,
        );

        usort($presentes, static fn (array $a, array $b): int => $a['nomComplet'] <=> $b['nomComplet']);

        return $presentes;
    }

    /** @return array<string, bool> */
    private function droits(Activity $activite): array
    {
        $droits = [];

        foreach (ChampActivite::cases() as $champ) {
            $droits[$champ->value] = $this->security->isGranted($champ->attribut(), $activite);
        }

        return $droits;
    }

    /** Alimente la bascule « Mes activités » (§4.2). */
    private function estMienne(Activity $activite): bool
    {
        $utilisateur = $this->security->getUser();

        return $utilisateur instanceof User && $activite->concerne($utilisateur);
    }

    private function date(?\DateTimeImmutable $date): ?string
    {
        return $date?->format('Y-m-d');
    }
}
