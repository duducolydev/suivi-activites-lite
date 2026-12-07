<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\User;
use App\Enum\RoleUtilisateur;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Annuaire des comptes pendant l'import.
 *
 * Charge les 27 agents de `donnees-initiales-DI.json` (§12.3), puis crée à la
 * demande les personnes citées dans le classeur mais absentes de l'annuaire,
 * marquées `a_verifier` (§12.4, règle 5).
 */
final class RegistreAgents
{
    /** @var array<string, User> Indexé par NormalisateurNom::cle(). */
    private array $parCle = [];

    /** @var array<string, true> Clés présentes dans l'annuaire JSON. */
    private array $clesAnnuaire = [];

    /** @var array<string, true> E-mails déjà attribués. */
    private array $emailsUtilises = [];

    /** Libellés de fonction déduits du champ `role` de l'annuaire. */
    private const FONCTIONS = [
        'directeur' => 'Directeur',
        'chef_division' => 'Chef de division',
        'chef_bureau' => 'Chef de bureau',
        'agent' => null,
    ];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserRepository $utilisateurs,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly NormalisateurResponsable $normalisateur,
    ) {
    }

    /** Reprend les comptes déjà en base pour que l'import reste relançable. */
    public function chargerExistants(): void
    {
        foreach ($this->utilisateurs->findAll() as $utilisateur) {
            $this->parCle[NormalisateurNom::cle($utilisateur->getNomComplet())] = $utilisateur;
            $this->emailsUtilises[mb_strtolower($utilisateur->getEmail())] = true;
        }
    }

    /**
     * Les 27 agents et l'organigramme. Les chefs (directeur, chef de division,
     * chef de bureau) reçoivent le rôle gestionnaire (§12.5).
     */
    public function chargerAnnuaire(string $cheminJson, string $motDePasseProvisoire, RapportImport $rapport): void
    {
        if (!is_file($cheminJson)) {
            throw new \RuntimeException(\sprintf('Annuaire introuvable : %s', $cheminJson));
        }

        $contenu = file_get_contents($cheminJson);

        if (false === $contenu) {
            throw new \RuntimeException(\sprintf('Annuaire illisible : %s', $cheminJson));
        }

        /** @var array{agents?: list<array{nom?: string, role?: string}>} $donnees */
        $donnees = json_decode($contenu, true, 512, \JSON_THROW_ON_ERROR);

        foreach ($donnees['agents'] ?? [] as $agent) {
            $nomComplet = trim((string) ($agent['nom'] ?? ''));

            if ('' === $nomComplet) {
                continue;
            }

            $roleBrut = (string) ($agent['role'] ?? 'agent');
            $cle = NormalisateurNom::cle($nomComplet);
            $this->clesAnnuaire[$cle] = true;

            $utilisateur = $this->parCle[$cle] ?? null;

            if (null === $utilisateur) {
                $utilisateur = $this->creer(
                    nomComplet: $nomComplet,
                    role: 'agent' === $roleBrut ? RoleUtilisateur::Agent : RoleUtilisateur::Gestionnaire,
                    motDePasseProvisoire: $motDePasseProvisoire,
                    aVerifier: true,
                );
                $rapport->incrementer('comptes_annuaire');
            }

            $utilisateur->setFonction(self::FONCTIONS[$roleBrut] ?? null);

            if ('agent' !== $roleBrut) {
                $utilisateur->setRole(RoleUtilisateur::Gestionnaire);
                $rapport->incrementer('gestionnaires');
            }
        }

        $this->em->flush();
    }

    /**
     * Rend le compte correspondant au libellé normalisé, en le créant si
     * l'annuaire ne le connaît pas.
     */
    public function resoudre(
        string $nomCanonique,
        ?string $matricule,
        string $motDePasseProvisoire,
        RapportImport $rapport,
    ): User {
        $canonique = $this->normalisateur->canoniser($nomCanonique);
        $cle = NormalisateurNom::cle($canonique);

        $utilisateur = $this->parCle[$cle] ?? null;

        if (null === $utilisateur) {
            $utilisateur = $this->creer(
                nomComplet: $canonique,
                role: RoleUtilisateur::Agent,
                motDePasseProvisoire: $motDePasseProvisoire,
                aVerifier: true,
            );

            // Un libellé d'un seul mot (« Abdourahmane ») est probablement un
            // prénom tronqué : le compte est créé mais l'identité reste à
            // confirmer auprès de la division.
            if (!str_contains(trim($canonique), ' ')) {
                $rapport->signalerAConfirmer($canonique);
            }
        }

        // Compté à chaque référence, pas à la création : le rapport doit dire
        // combien d'activités dépendent d'un compte absent de l'annuaire.
        if (!$this->estDansAnnuaire($canonique)) {
            $rapport->signalerCompteCree($canonique);
        }

        // Le matricule du classeur complète la fiche quand elle n'en a pas.
        if (null !== $matricule && null === $utilisateur->getMatricule()) {
            $utilisateur->setMatricule($matricule);
        }

        return $utilisateur;
    }

    public function estDansAnnuaire(string $nomCanonique): bool
    {
        return isset($this->clesAnnuaire[NormalisateurNom::cle($this->normalisateur->canoniser($nomCanonique))]);
    }

    /** Compte gestionnaire initial, lu depuis l'environnement (§3). */
    public function assurerAdministrateur(string $email, string $motDePasseClair): User
    {
        $existant = $this->utilisateurs->findOneByEmail($email);

        if (null !== $existant) {
            return $existant;
        }

        $admin = new User();
        $admin
            ->setNom('ADMINISTRATEUR')
            ->setPrenom('Compte')
            ->setEmail($email)
            ->setFonction('Administrateur de l\'application')
            ->setRole(RoleUtilisateur::Gestionnaire)
            ->setActif(true)
            ->setMustChangePassword(true)
            ->setAVerifier(false)
            ->setPassword($this->hasher->hashPassword($admin, $motDePasseClair));

        $this->em->persist($admin);
        $this->em->flush();

        $this->parCle[NormalisateurNom::cle($admin->getNomComplet())] = $admin;
        $this->emailsUtilises[mb_strtolower($email)] = true;

        return $admin;
    }

    private function creer(
        string $nomComplet,
        RoleUtilisateur $role,
        string $motDePasseProvisoire,
        bool $aVerifier,
    ): User {
        ['prenom' => $prenom, 'nom' => $nom] = NormalisateurNom::decouper($nomComplet);

        $utilisateur = new User();
        $utilisateur
            ->setNom($nom)
            ->setPrenom($prenom)
            ->setEmail($this->emailDisponible($prenom, $nom))
            ->setRole($role)
            ->setActif(true)
            ->setMustChangePassword(true)
            ->setAVerifier($aVerifier)
            ->setPassword($this->hasher->hashPassword($utilisateur, $motDePasseProvisoire));

        $this->em->persist($utilisateur);
        $this->parCle[NormalisateurNom::cle($nomComplet)] = $utilisateur;

        return $utilisateur;
    }

    /** Les homonymes reçoivent un suffixe numérique plutôt qu'un doublon. */
    private function emailDisponible(string $prenom, string $nom): string
    {
        $base = NormalisateurNom::email($prenom, $nom);

        if (!isset($this->emailsUtilises[mb_strtolower($base)])) {
            $this->emailsUtilises[mb_strtolower($base)] = true;

            return $base;
        }

        [$locale, $domaine] = explode('@', $base, 2);

        for ($suffixe = 2; $suffixe < 100; ++$suffixe) {
            $candidat = \sprintf('%s%d@%s', $locale, $suffixe, $domaine);

            if (!isset($this->emailsUtilises[mb_strtolower($candidat)])) {
                $this->emailsUtilises[mb_strtolower($candidat)] = true;

                return $candidat;
            }
        }

        throw new \RuntimeException(\sprintf('Impossible de générer un e-mail unique pour « %s %s ».', $prenom, $nom));
    }
}
