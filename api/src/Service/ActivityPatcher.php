<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Activity;
use App\Entity\ActivityLog;
use App\Entity\ActivityUser;
use App\Entity\User;
use App\Enum\ChampActivite;
use App\Enum\RoleAssignation;
use App\Enum\StatutActivite;
use App\Repository\ProjectRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Applique un PATCH partiel sur une activité (§11).
 *
 * La grille envoie un seul champ à la fois, mais rien n'empêche d'en envoyer
 * plusieurs. Chaque champ est autorisé séparément : un agent qui pousserait
 * `statut` et `dateFin` dans la même requête verrait la requête entière
 * refusée, plutôt qu'un enregistrement partiel silencieux.
 */
final class ActivityPatcher
{
    public function __construct(
        private readonly Security $security,
        private readonly ValidatorInterface $validator,
        private readonly ProjectRepository $projets,
        private readonly UserRepository $utilisateurs,
        private readonly EntityManagerInterface $em,
    ) {
    }

    /**
     * @param array<string, mixed> $charge
     *
     * @return list<string> les champs effectivement modifiés
     */
    public function appliquer(Activity $activite, array $charge): array
    {
        if ([] === $charge) {
            throw new BadRequestHttpException('Aucun champ à modifier.');
        }

        $champs = $this->resoudreChamps($charge);
        $this->verifierDroits($activite, $champs);

        $violations = new ConstraintViolationList();
        $modifies = [];
        $agentsAvant = $this->instantaneAgents($activite, $champs);

        foreach ($champs as $nom => $champ) {
            $this->affecter($activite, $champ, $charge[$nom], $violations);
            $modifies[] = $nom;
        }

        if ($violations->count() > 0) {
            $this->refuser($activite, $violations);
        }

        if (
            \array_key_exists('avancement', $charge)
            && \is_numeric($charge['avancement'])
            && 100 === (int) $charge['avancement']
        ) {
            $activite->setStatut(StatutActivite::Termine);
        }

        // Contraintes portées par l'entité : avancement dans 0-100, date de
        // fin postérieure à la date de début (§13, critère 3).
        $violationsEntite = $this->validator->validate($activite);

        if ($violationsEntite->count() > 0) {
            $this->refuser($activite, $violationsEntite);
        }

        $auteur = $this->security->getUser();

        if ($auteur instanceof User) {
            $activite->setUpdatedBy($auteur);
        }

        $this->journaliserAgents($activite, $agentsAvant, $auteur instanceof User ? $auteur : null);

        return $modifies;
    }

    /**
     * Les rattachements vivent dans une entité séparée : un changement de
     * responsable ne modifie aucun champ scalaire de l'activité, donc ni
     * ActivityLogListener ni le callback PreUpdate ne se déclenchent. On relève
     * donc l'état avant modification pour le journaliser à la main.
     *
     * @param array<string, ChampActivite> $champs
     *
     * @return array<string, string>
     */
    private function instantaneAgents(Activity $activite, array $champs): array
    {
        $instantane = [];

        if (isset($champs[ChampActivite::Responsables->value])) {
            $instantane['Responsables'] = $this->listerNoms($activite->getResponsables());
        }

        if (isset($champs[ChampActivite::Appuis->value])) {
            $instantane['Appui'] = $this->listerNoms($activite->getAppuis());
        }

        return $instantane;
    }

    /** @param array<string, string> $avant */
    private function journaliserAgents(Activity $activite, array $avant, ?User $auteur): void
    {
        foreach ($avant as $libelle => $valeurAvant) {
            $valeurApres = 'Responsables' === $libelle
                ? $this->listerNoms($activite->getResponsables())
                : $this->listerNoms($activite->getAppuis());

            if ($valeurAvant === $valeurApres) {
                continue;
            }

            $log = (new ActivityLog())
                ->setActivity($activite)
                ->setUser($auteur)
                ->setChamp($libelle)
                ->setAncienneValeur('' === $valeurAvant ? null : $valeurAvant)
                ->setNouvelleValeur('' === $valeurApres ? null : $valeurApres);

            $this->em->persist($log);

            // Rend l'activité « sale » pour Doctrine, afin que updated_at et
            // updated_by soient bien réécrits.
            $activite->setUpdatedAt(new \DateTimeImmutable());
        }
    }

    /** @param list<User> $agents */
    private function listerNoms(array $agents): string
    {
        $noms = array_map(static fn (User $u): string => $u->getNomComplet(), $agents);
        sort($noms);

        return implode(', ', $noms);
    }

    /**
     * @param array<string, mixed> $charge
     *
     * @return array<string, ChampActivite>
     */
    private function resoudreChamps(array $charge): array
    {
        $champs = [];
        $inconnus = [];

        foreach (array_keys($charge) as $nom) {
            $champ = ChampActivite::depuisNom((string) $nom);

            if (null === $champ) {
                $inconnus[] = (string) $nom;

                continue;
            }

            $champs[$champ->value] = $champ;
        }

        if ([] !== $inconnus) {
            throw new BadRequestHttpException(\sprintf(
                'Champs inconnus : %s. Champs acceptés : %s.',
                implode(', ', $inconnus),
                implode(', ', ChampActivite::noms()),
            ));
        }

        return $champs;
    }

    /** @param array<string, ChampActivite> $champs */
    private function verifierDroits(Activity $activite, array $champs): void
    {
        $refuses = [];

        foreach ($champs as $champ) {
            if (!$this->security->isGranted($champ->attribut(), $activite)) {
                $refuses[] = $champ->value;
            }
        }

        if ([] === $refuses) {
            return;
        }

        if ($activite->estArchivee()) {
            throw new AccessDeniedHttpException(
                'Cette activité est archivée. Restaurez-la avant de la modifier.'
            );
        }

        throw new AccessDeniedHttpException(\sprintf(
            'Vous n\'avez pas le droit de modifier : %s.',
            implode(', ', $refuses),
        ));
    }

    private function affecter(
        Activity $activite,
        ChampActivite $champ,
        mixed $valeur,
        ConstraintViolationList $violations,
    ): void {
        match ($champ) {
            ChampActivite::Statut => $this->affecterStatut($activite, $valeur, $violations),
            ChampActivite::Avancement => $this->affecterAvancement($activite, $valeur, $violations),
            ChampActivite::Echeance => $activite->setEcheance($this->date($valeur, 'echeance', $violations)),
            ChampActivite::DateDebut => $activite->setDateDebut($this->date($valeur, 'dateDebut', $violations)),
            ChampActivite::DateFin => $activite->setDateFin($this->date($valeur, 'dateFin', $violations)),
            ChampActivite::Motif => $activite->setMotif($this->texte($valeur, 'motif', $violations, 255)),
            ChampActivite::Observations => $activite->setObservations($this->texte($valeur, 'observations', $violations)),
            ChampActivite::Superviseur => $activite->setSuperviseur($this->texte($valeur, 'superviseur', $violations, 255)),
            ChampActivite::Intitule => $this->affecterIntitule($activite, $valeur, $violations),
            ChampActivite::ProjetId => $this->affecterProjet($activite, $valeur, $violations),
            ChampActivite::Responsables => $this->affecterAgents($activite, $valeur, RoleAssignation::Responsable, 'responsables', $violations),
            ChampActivite::Appuis => $this->affecterAgents($activite, $valeur, RoleAssignation::Appui, 'appuis', $violations),
        };
    }

    private function affecterStatut(Activity $activite, mixed $valeur, ConstraintViolationList $violations): void
    {
        $statut = \is_string($valeur) ? StatutActivite::tryFrom($valeur) : null;

        if (null === $statut) {
            $violations->add($this->violation(
                'statut',
                \sprintf('Statut invalide. Valeurs acceptées : %s.', implode(', ', StatutActivite::valeurs())),
            ));

            return;
        }

        $activite->setStatut($statut);
    }

    private function affecterAvancement(Activity $activite, mixed $valeur, ConstraintViolationList $violations): void
    {
        if (!is_numeric($valeur)) {
            $violations->add($this->violation('avancement', "L'avancement doit être un nombre entre 0 et 100."));

            return;
        }

        $activite->setAvancement((int) $valeur);
    }

    private function affecterIntitule(Activity $activite, mixed $valeur, ConstraintViolationList $violations): void
    {
        if (!\is_string($valeur) || '' === trim($valeur)) {
            $violations->add($this->violation('intitule', "L'intitulé de l'activité est obligatoire."));

            return;
        }

        $activite->setIntitule(trim($valeur));
    }

    private function affecterProjet(Activity $activite, mixed $valeur, ConstraintViolationList $violations): void
    {
        $projet = is_numeric($valeur) ? $this->projets->find((int) $valeur) : null;

        if (null === $projet) {
            $violations->add($this->violation('projetId', 'Projet introuvable.'));

            return;
        }

        $activite->setProject($projet);
    }

    /**
     * Remplace les rattachements du rôle visé, sans toucher à l'autre rôle :
     * envoyer `responsables` seul ne doit pas effacer l'appui.
     *
     * Le calcul se fait par différence et non par vidage-rechargement. Dans un
     * même flush, Doctrine émet les INSERT avant les DELETE : retirer puis
     * remettre le même agent recréerait le triplet
     * (activity_id, user_id, role) et violerait sa contrainte d'unicité.
     */
    private function affecterAgents(
        Activity $activite,
        mixed $valeur,
        RoleAssignation $role,
        string $chemin,
        ConstraintViolationList $violations,
    ): void {
        if (!\is_array($valeur)) {
            $violations->add($this->violation($chemin, 'Une liste d\'identifiants d\'agents est attendue.'));

            return;
        }

        $voulus = [];

        foreach ($valeur as $identifiant) {
            if (!is_numeric($identifiant)) {
                $violations->add($this->violation($chemin, 'Identifiant d\'agent invalide.'));

                return;
            }

            $agent = $this->utilisateurs->find((int) $identifiant);

            if (null === $agent) {
                $violations->add($this->violation($chemin, \sprintf('Agent %d introuvable.', (int) $identifiant)));

                return;
            }

            $voulus[(int) $agent->getId()] = $agent;
        }

        $dejaPresents = [];

        foreach ($activite->getAssignations()->toArray() as $assignation) {
            if ($role !== $assignation->getRole()) {
                continue;
            }

            $identifiant = (int) $assignation->getUser()?->getId();

            if (isset($voulus[$identifiant])) {
                // Rattachement conservé tel quel : on n'y touche pas.
                $dejaPresents[$identifiant] = true;

                continue;
            }

            $activite->removeAssignation($assignation);
        }

        foreach ($voulus as $identifiant => $agent) {
            if (!isset($dejaPresents[$identifiant])) {
                $activite->addAssignation(new ActivityUser($agent, $role));
            }
        }
    }

    private function date(mixed $valeur, string $chemin, ConstraintViolationList $violations): ?\DateTimeImmutable
    {
        if (null === $valeur || '' === $valeur) {
            return null;
        }

        if (!\is_string($valeur)) {
            $violations->add($this->violation($chemin, 'Date attendue au format jj/mm/aaaa.'));

            return null;
        }

        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $valeur);

        if (false === $date) {
            $violations->add($this->violation($chemin, \sprintf('Date « %s » invalide.', $valeur)));

            return null;
        }

        return $date;
    }

    private function texte(
        mixed $valeur,
        string $chemin,
        ConstraintViolationList $violations,
        ?int $longueurMax = null,
    ): ?string {
        if (null === $valeur) {
            return null;
        }

        if (!\is_string($valeur)) {
            $violations->add($this->violation($chemin, 'Texte attendu.'));

            return null;
        }

        $texte = trim($valeur);

        if ('' === $texte) {
            return null;
        }

        if (null !== $longueurMax && mb_strlen($texte) > $longueurMax) {
            $violations->add($this->violation(
                $chemin,
                \sprintf('Ce texte ne doit pas dépasser %d caractères.', $longueurMax),
            ));

            return null;
        }

        return $texte;
    }

    private function violation(string $chemin, string $message): ConstraintViolation
    {
        return new ConstraintViolation($message, $message, [], null, $chemin, null);
    }

    private function refuser(Activity $activite, ConstraintViolationList|\Symfony\Component\Validator\ConstraintViolationListInterface $violations): never
    {
        $premier = $violations->get(0);

        throw new UnprocessableEntityHttpException(
            (string) $premier->getMessage(),
            new ValidationFailedException($activite, $violations),
        );
    }
}
