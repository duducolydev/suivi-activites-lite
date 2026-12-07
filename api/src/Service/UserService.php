<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Enum\RoleUtilisateur;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Gestion des comptes, réservée aux gestionnaires (§9).
 *
 * Désactiver un agent l'empêche de se connecter, mais ses activités et son
 * historique sont conservés : on ne supprime jamais un compte.
 */
final class UserService
{
    private const CHAMPS = [
        'nom',
        'prenom',
        'email',
        'fonction',
        'matricule',
        'role',
        'actif',
        'aVerifier',
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $utilisateurs,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly Security $security,
    ) {
    }

    /**
     * @param array<string, mixed> $charge
     *
     * @return array{utilisateur: User, motDePasseProvisoire: string}
     */
    public function creer(array $charge): array
    {
        $this->refuserChampsInconnus($charge);

        $utilisateur = new User();
        $violations = new ConstraintViolationList();

        $this->appliquer($utilisateur, $charge, $violations, obligatoires: true);

        if ($violations->count() > 0) {
            $this->refuser($utilisateur, $violations);
        }

        $provisoire = self::engendrerMotDePasse();
        $utilisateur
            ->setPassword($this->hasher->hashPassword($utilisateur, $provisoire))
            ->setMustChangePassword(true);

        $this->em->persist($utilisateur);

        return ['utilisateur' => $utilisateur, 'motDePasseProvisoire' => $provisoire];
    }

    /** @param array<string, mixed> $charge */
    public function modifier(User $utilisateur, array $charge): User
    {
        if ([] === $charge) {
            throw new BadRequestHttpException('Aucun champ à modifier.');
        }

        $this->refuserChampsInconnus($charge);

        $violations = new ConstraintViolationList();
        $this->appliquer($utilisateur, $charge, $violations, obligatoires: false);

        if ($violations->count() > 0) {
            $this->refuser($utilisateur, $violations);
        }

        return $utilisateur;
    }

    /**
     * Ce qu'un compte laisserait derrière lui s'il était supprimé.
     *
     * @return array<string, int> libellé → nombre, les entrées à zéro exclues
     */
    public function traces(User $utilisateur): array
    {
        $compter = function (string $dql) use ($utilisateur): int {
            return (int) $this->em
                ->createQuery($dql)
                ->setParameter('u', $utilisateur)
                ->getSingleScalarResult();
        };

        $traces = [
            'activités dont il est responsable ou en appui' => $compter(
                'SELECT COUNT(au.id) FROM App\Entity\ActivityUser au WHERE au.user = :u',
            ),
            'lignes d\'historique à son nom' => $compter(
                'SELECT COUNT(l.id) FROM App\Entity\ActivityLog l WHERE l.user = :u',
            ),
            'tâches qui lui sont assignées' => $compter(
                'SELECT COUNT(t.id) FROM App\Entity\Task t WHERE t.assignee = :u',
            ),
            'tâches qu\'il a créées' => $compter(
                'SELECT COUNT(t.id) FROM App\Entity\Task t WHERE t.createdBy = :u',
            ),
            'activités qu\'il a archivées' => $compter(
                'SELECT COUNT(a.id) FROM App\Entity\Activity a WHERE a.archivedBy = :u',
            ),
            'activités qu\'il a modifiées en dernier' => $compter(
                'SELECT COUNT(a.id) FROM App\Entity\Activity a WHERE a.updatedBy = :u',
            ),
        ];

        return array_filter($traces, static fn (int $nombre): bool => $nombre > 0);
    }

    /**
     * Supprime définitivement un compte.
     *
     * Par défaut, refuse de supprimer un compte qui a laissé des traces : ses
     * rattachements disparaîtraient et son nom s'effacerait du journal. Le cas
     * courant — un compte créé par erreur, ou un doublon de l'import — passe
     * sans résistance. `$force` lève le garde-fou, après que l'interface a
     * montré ce qui sera perdu.
     *
     * @return array<string, int> les traces effacées
     */
    public function supprimer(User $utilisateur, bool $force = false): array
    {
        if ($this->security->getUser() === $utilisateur) {
            throw new UnprocessableEntityHttpException(
                'Vous ne pouvez pas supprimer votre propre compte.',
            );
        }

        // Seul un gestionnaire *actif* compte : supprimer un gestionnaire
        // déjà désactivé ne retire l'accès à personne.
        if (
            $utilisateur->estGestionnaire()
            && $utilisateur->isActif()
            && $this->compterGestionnairesActifs() <= 1
        ) {
            throw new UnprocessableEntityHttpException(
                'C\'est le dernier compte gestionnaire actif : le supprimer rendrait '
                .'l\'administration inaccessible.',
            );
        }

        $traces = $this->traces($utilisateur);

        if ([] !== $traces && !$force) {
            throw new ConflictHttpException(\sprintf(
                'Ce compte a laissé des traces (%s). Désactivez-le plutôt, ou confirmez '
                .'la suppression définitive.',
                implode(', ', array_map(
                    static fn (string $libelle, int $nombre): string => \sprintf('%d %s', $nombre, $libelle),
                    array_keys($traces),
                    array_values($traces),
                )),
            ));
        }

        $this->em->remove($utilisateur);

        return $traces;
    }

    private function compterGestionnairesActifs(): int
    {
        return (int) $this->em
            ->createQuery(
                'SELECT COUNT(u.id) FROM App\Entity\User u '
                .'WHERE u.role = :role AND u.actif = true',
            )
            ->setParameter('role', RoleUtilisateur::Gestionnaire)
            ->getSingleScalarResult();
    }

    /**
     * Réinitialise le mot de passe et renvoie le provisoire une seule fois,
     * pour que le gestionnaire puisse le transmettre.
     */
    public function reinitialiserMotDePasse(User $utilisateur): string
    {
        $provisoire = self::engendrerMotDePasse();

        $utilisateur
            ->setPassword($this->hasher->hashPassword($utilisateur, $provisoire))
            ->setMustChangePassword(true);

        return $provisoire;
    }

    /**
     * @param array<string, mixed> $charge
     */
    private function appliquer(
        User $utilisateur,
        array $charge,
        ConstraintViolationList $violations,
        bool $obligatoires,
    ): void {
        foreach (['nom', 'prenom'] as $champ) {
            if (!\array_key_exists($champ, $charge)) {
                if ($obligatoires && 'nom' === $champ) {
                    $violations->add($this->violation($champ, 'Le nom est obligatoire.'));
                }

                continue;
            }

            $valeur = trim((string) $charge[$champ]);

            if ('nom' === $champ && '' === $valeur) {
                $violations->add($this->violation($champ, 'Le nom est obligatoire.'));

                continue;
            }

            'nom' === $champ ? $utilisateur->setNom($valeur) : $utilisateur->setPrenom($valeur);
        }

        if (\array_key_exists('email', $charge) || $obligatoires) {
            $email = trim((string) ($charge['email'] ?? ''));

            if ('' === $email || false === filter_var($email, \FILTER_VALIDATE_EMAIL)) {
                $violations->add($this->violation('email', "L'adresse e-mail n'est pas valide."));
            } else {
                $existant = $this->utilisateurs->findOneByEmail($email);

                if (null !== $existant && $existant !== $utilisateur) {
                    $violations->add(
                        $this->violation('email', 'Cette adresse e-mail est déjà utilisée.'),
                    );
                } else {
                    $utilisateur->setEmail($email);
                }
            }
        }

        if (\array_key_exists('fonction', $charge)) {
            $fonction = trim((string) ($charge['fonction'] ?? ''));
            $utilisateur->setFonction('' === $fonction ? null : $fonction);
        }

        if (\array_key_exists('matricule', $charge)) {
            $matricule = trim((string) ($charge['matricule'] ?? ''));

            if ('' === $matricule) {
                $utilisateur->setMatricule(null);
            } else {
                $existant = $this->utilisateurs->findOneBy(['matricule' => $matricule]);

                if (null !== $existant && $existant !== $utilisateur) {
                    $violations->add(
                        $this->violation('matricule', 'Ce matricule est déjà utilisé.'),
                    );
                } else {
                    $utilisateur->setMatricule($matricule);
                }
            }
        }

        if (\array_key_exists('role', $charge)) {
            $role = RoleUtilisateur::tryFrom((string) $charge['role']);

            if (null === $role) {
                $violations->add($this->violation('role', 'Rôle inconnu.'));
            } else {
                $this->verifierChangementDeRole($utilisateur, $role, $violations);
                $utilisateur->setRole($role);
            }
        }

        if (\array_key_exists('actif', $charge)) {
            if (!\is_bool($charge['actif'])) {
                $violations->add($this->violation('actif', 'Valeur attendue : vrai ou faux.'));
            } else {
                $this->verifierDesactivation($utilisateur, $charge['actif'], $violations);
                $utilisateur->setActif($charge['actif']);
            }
        }

        if (\array_key_exists('aVerifier', $charge) && \is_bool($charge['aVerifier'])) {
            $utilisateur->setAVerifier($charge['aVerifier']);
        }
    }

    /** On ne se retire pas soi-même le rôle qui donne accès à cet écran. */
    private function verifierChangementDeRole(
        User $utilisateur,
        RoleUtilisateur $role,
        ConstraintViolationList $violations,
    ): void {
        if (RoleUtilisateur::Gestionnaire === $role) {
            return;
        }

        if ($this->security->getUser() === $utilisateur) {
            $violations->add($this->violation(
                'role',
                'Vous ne pouvez pas retirer votre propre rôle de gestionnaire.',
            ));
        }
    }

    /** Ni se désactiver soi-même. */
    private function verifierDesactivation(
        User $utilisateur,
        bool $actif,
        ConstraintViolationList $violations,
    ): void {
        if (!$actif && $this->security->getUser() === $utilisateur) {
            $violations->add($this->violation(
                'actif',
                'Vous ne pouvez pas désactiver votre propre compte.',
            ));
        }
    }

    /** @param array<string, mixed> $charge */
    private function refuserChampsInconnus(array $charge): void
    {
        $inconnus = array_diff(array_keys($charge), self::CHAMPS);

        if ([] !== $inconnus) {
            throw new BadRequestHttpException(\sprintf(
                'Champs inconnus : %s. Champs acceptés : %s.',
                implode(', ', $inconnus),
                implode(', ', self::CHAMPS),
            ));
        }
    }

    /**
     * Mot de passe provisoire lisible à l'oral, pour être transmis de vive
     * voix sans ambiguïté : ni 0/O ni 1/l/I.
     */
    private static function engendrerMotDePasse(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';
        $taille = \strlen($alphabet) - 1;
        $motDePasse = '';

        for ($i = 0; $i < 12; ++$i) {
            $motDePasse .= $alphabet[random_int(0, $taille)];
        }

        return $motDePasse;
    }

    private function violation(string $chemin, string $message): ConstraintViolation
    {
        return new ConstraintViolation($message, $message, [], null, $chemin, null);
    }

    private function refuser(User $utilisateur, ConstraintViolationList $violations): never
    {
        throw new UnprocessableEntityHttpException(
            (string) $violations->get(0)->getMessage(),
            new ValidationFailedException($utilisateur, $violations),
        );
    }
}
