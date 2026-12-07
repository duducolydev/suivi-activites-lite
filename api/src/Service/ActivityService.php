<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Activity;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\StatutActivite;
use App\Repository\ActivityRepository;
use App\Repository\ProjectRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Création, archivage, restauration et suppression d'activités (§7 et §11).
 *
 * Réservé aux gestionnaires : les droits sont vérifiés par le contrôleur via
 * ActivityVoter avant d'arriver ici.
 */
final class ActivityService
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ProjectRepository $projets,
        private readonly ActivityRepository $activites,
        private readonly ActivityPatcher $patcher,
        private readonly Security $security,
    ) {
    }

    /**
     * Crée une activité. Le projet est désigné par son identifiant, ou par son
     * nom — auquel cas il est créé s'il n'existe pas encore (§4.1 : « liste
     * avec saisie libre »).
     *
     * @param array<string, mixed> $charge
     */
    public function creer(array $charge): Activity
    {
        $violations = new ConstraintViolationList();
        $projet = $this->projet($charge, $violations);
        $intitule = trim((string) ($charge['intitule'] ?? ''));

        if ('' === $intitule) {
            $violations->add(new ConstraintViolation(
                "L'intitulé de l'activité est obligatoire.",
                null,
                [],
                null,
                'intitule',
                null,
            ));
        }

        if ($violations->count() > 0) {
            throw new UnprocessableEntityHttpException(
                (string) $violations->get(0)->getMessage(),
                new ValidationFailedException($charge, $violations),
            );
        }

        \assert($projet instanceof Project);

        $activite = new Activity();
        $activite
            ->setProject($projet)
            ->setIntitule($intitule)
            ->setStatut(StatutActivite::NonDemarre);

        $this->em->persist($activite);

        // Les autres champs passent par le même chemin que l'édition en
        // cellule : mêmes validations, mêmes droits, mêmes messages.
        $reste = array_diff_key($charge, array_flip(['intitule', 'projet', 'projetId']));

        if ([] !== $reste) {
            $this->patcher->appliquer($activite, $reste);
        }

        $auteur = $this->security->getUser();

        if ($auteur instanceof User) {
            $activite->setUpdatedBy($auteur);
        }

        return $activite;
    }

    /**
     * @param list<int> $identifiants
     *
     * @return list<Activity> les activités effectivement archivées
     */
    public function archiver(array $identifiants): array
    {
        $archiviste = $this->security->getUser();
        $maintenant = new \DateTimeImmutable();
        $archivees = [];

        foreach ($this->trouver($identifiants) as $activite) {
            if ($activite->estArchivee()) {
                continue;
            }

            $activite
                ->setArchivedAt($maintenant)
                ->setArchivedBy($archiviste instanceof User ? $archiviste : null);

            $archivees[] = $activite;
        }

        return $archivees;
    }

    /**
     * @param list<int> $identifiants
     *
     * @return list<Activity>
     */
    public function restaurer(array $identifiants): array
    {
        $restaurees = [];

        foreach ($this->trouver($identifiants) as $activite) {
            if (!$activite->estArchivee()) {
                continue;
            }

            $activite->setArchivedAt(null)->setArchivedBy(null);
            $restaurees[] = $activite;
        }

        return $restaurees;
    }

    /** Suppression logique : rien n'est effacé physiquement (§7). */
    public function supprimer(Activity $activite): void
    {
        $activite->setDeletedAt(new \DateTimeImmutable());
    }

    /**
     * @param list<int> $identifiants
     *
     * @return list<Activity>
     */
    private function trouver(array $identifiants): array
    {
        if ([] === $identifiants) {
            return [];
        }

        return $this->activites->findBy(['id' => $identifiants]);
    }

    /** @param array<string, mixed> $charge */
    private function projet(array $charge, ConstraintViolationList $violations): ?Project
    {
        if (isset($charge['projetId']) && is_numeric($charge['projetId'])) {
            $projet = $this->projets->find((int) $charge['projetId']);

            if (null === $projet) {
                $violations->add(new ConstraintViolation(
                    'Projet introuvable.',
                    null,
                    [],
                    null,
                    'projetId',
                    null,
                ));
            }

            return $projet;
        }

        $nom = trim((string) ($charge['projet'] ?? ''));

        if ('' === $nom) {
            $violations->add(new ConstraintViolation(
                'Le projet est obligatoire.',
                null,
                [],
                null,
                'projet',
                null,
            ));

            return null;
        }

        $projet = $this->projets->findOneByNom($nom);

        if (null === $projet) {
            $projet = new Project($nom);
            $this->em->persist($projet);
        }

        return $projet;
    }
}
