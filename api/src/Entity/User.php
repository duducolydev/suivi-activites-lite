<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RoleUtilisateur;
use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Bridge\Doctrine\Validator\Constraints\UniqueEntity;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'users')]
#[ORM\HasLifecycleCallbacks]
#[UniqueEntity(fields: ['email'], message: 'Cette adresse e-mail est déjà utilisée.')]
#[UniqueEntity(fields: ['matricule'], message: 'Ce matricule est déjà utilisé.', ignoreNull: true)]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 120)]
    #[Assert\NotBlank(message: 'Le nom est obligatoire.')]
    private string $nom = '';

    #[ORM\Column(length: 120)]
    private string $prenom = '';

    #[ORM\Column(length: 180, unique: true)]
    #[Assert\NotBlank(message: "L'adresse e-mail est obligatoire.")]
    #[Assert\Email(message: "L'adresse e-mail « {{ value }} » n'est pas valide.")]
    private string $email = '';

    /** Matricule ANSD extrait des crochets de la colonne Responsable : [1525], [P7519]. */
    #[ORM\Column(length: 20, unique: true, nullable: true)]
    private ?string $matricule = null;

    #[ORM\Column]
    private string $password = '';

    #[ORM\Column(length: 180, nullable: true)]
    private ?string $fonction = null;

    #[ORM\Column(length: 20, enumType: RoleUtilisateur::class)]
    private RoleUtilisateur $role = RoleUtilisateur::Agent;

    #[ORM\Column(options: ['default' => true])]
    private bool $actif = true;

    #[ORM\Column(options: ['default' => true])]
    private bool $mustChangePassword = true;

    /**
     * Compte créé par l'import dont l'identité ou l'e-mail reste à confirmer :
     * tous les e-mails sont des placeholders `prenom.nom@ansd.sn` (§12.5).
     */
    #[ORM\Column(options: ['default' => false])]
    private bool $aVerifier = false;

    /** Réservé à la V2 (organigramme). Non utilisé en V1. */
    #[ORM\Column(nullable: true)]
    private ?int $orgUnitId = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getNom(): string
    {
        return $this->nom;
    }

    public function setNom(string $nom): static
    {
        $this->nom = $nom;

        return $this;
    }

    public function getPrenom(): string
    {
        return $this->prenom;
    }

    public function setPrenom(string $prenom): static
    {
        $this->prenom = $prenom;

        return $this;
    }

    /** Prénom puis nom, tel qu'affiché dans la grille et l'export. */
    public function getNomComplet(): string
    {
        return trim($this->prenom.' '.$this->nom);
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function setEmail(string $email): static
    {
        $this->email = $email;

        return $this;
    }

    public function getMatricule(): ?string
    {
        return $this->matricule;
    }

    public function setMatricule(?string $matricule): static
    {
        $this->matricule = $matricule;

        return $this;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function setPassword(string $password): static
    {
        $this->password = $password;

        return $this;
    }

    public function getFonction(): ?string
    {
        return $this->fonction;
    }

    public function setFonction(?string $fonction): static
    {
        $this->fonction = $fonction;

        return $this;
    }

    public function getRole(): RoleUtilisateur
    {
        return $this->role;
    }

    public function setRole(RoleUtilisateur $role): static
    {
        $this->role = $role;

        return $this;
    }

    public function estGestionnaire(): bool
    {
        return RoleUtilisateur::Gestionnaire === $this->role;
    }

    public function isActif(): bool
    {
        return $this->actif;
    }

    public function setActif(bool $actif): static
    {
        $this->actif = $actif;

        return $this;
    }

    public function isMustChangePassword(): bool
    {
        return $this->mustChangePassword;
    }

    public function setMustChangePassword(bool $mustChangePassword): static
    {
        $this->mustChangePassword = $mustChangePassword;

        return $this;
    }

    public function isAVerifier(): bool
    {
        return $this->aVerifier;
    }

    public function setAVerifier(bool $aVerifier): static
    {
        $this->aVerifier = $aVerifier;

        return $this;
    }

    public function getOrgUnitId(): ?int
    {
        return $this->orgUnitId;
    }

    public function setOrgUnitId(?int $orgUnitId): static
    {
        $this->orgUnitId = $orgUnitId;

        return $this;
    }

    public function getUserIdentifier(): string
    {
        return $this->email;
    }

    /** @return list<string> */
    public function getRoles(): array
    {
        $roles = ['ROLE_USER', $this->role->roleSecurity()];

        // Un gestionnaire a aussi tous les droits d'un agent.
        if ($this->estGestionnaire()) {
            $roles[] = RoleUtilisateur::Agent->roleSecurity();
        }

        return array_values(array_unique($roles));
    }

    public function eraseCredentials(): void
    {
        // Aucune donnée sensible temporaire n'est conservée sur l'entité.
    }
}
