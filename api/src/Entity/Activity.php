<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RoleAssignation;
use App\Enum\StatutActivite;
use App\Repository\ActivityRepository;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Validator\Constraints as Assert;

#[ORM\Entity(repositoryClass: ActivityRepository::class)]
#[ORM\Table(name: 'activities')]
#[ORM\Index(name: 'idx_activities_statut', columns: ['statut'])]
#[ORM\Index(name: 'idx_activities_archived_at', columns: ['archived_at'])]
#[ORM\HasLifecycleCallbacks]
#[Assert\Expression(
    'this.getDateFin() === null or this.getDateDebut() === null or this.getDateFin() >= this.getDateDebut()',
    message: 'La date de fin ne peut pas être antérieure à la date de début.',
)]
class Activity implements SoftDeletable
{
    use TimestampableTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Project::class, inversedBy: 'activities')]
    #[ORM\JoinColumn(nullable: false)]
    #[Assert\NotNull(message: 'Le projet est obligatoire.')]
    private ?Project $project = null;

    #[ORM\Column(type: Types::TEXT)]
    #[Assert\NotBlank(message: "L'intitulé de l'activité est obligatoire.")]
    private string $intitule = '';

    /** Début de la fenêtre planifiée (colonne « date de début » du classeur). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateDebut = null;

    /** Fin de la fenêtre planifiée (colonne « date de fin » du classeur). */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $dateFin = null;

    /**
     * Date courte de la colonne « Échéance », renseignée sur 22 lignes seulement.
     * Distincte de dateFin : ne pas les fusionner (§10).
     */
    #[ORM\Column(type: Types::DATE_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $echeance = null;

    #[ORM\Column(length: 30, enumType: StatutActivite::class)]
    private StatutActivite $statut = StatutActivite::ARenseigner;

    #[ORM\Column(type: Types::SMALLINT, options: ['default' => 0])]
    #[Assert\Range(
        notInRangeMessage: "L'avancement doit être compris entre {{ min }} et {{ max }} %.",
        min: 0,
        max: 100,
    )]
    private int $avancement = 0;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $motif = null;

    #[ORM\Column(type: Types::TEXT, nullable: true)]
    private ?string $observations = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $superviseur = null;

    /** Feuille d'origine : « S2 2026 » ou « S1 2026 ». */
    #[ORM\Column(length: 20, nullable: true)]
    private ?string $sourceImport = null;

    /**
     * Texte exact de la colonne Responsable du classeur, par exemple
     * « Aminata NGOM & Moussa & Papa Babacar », pour pouvoir auditer la
     * normalisation après coup (§10).
     */
    #[ORM\Column(length: 255, nullable: true)]
    private ?string $responsableBrut = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $archivedAt = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $archivedBy = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: true, onDelete: 'SET NULL')]
    private ?User $updatedBy = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE, nullable: true)]
    private ?\DateTimeImmutable $deletedAt = null;

    /** Réservé à la V2 (organigramme). Non utilisé en V1. */
    #[ORM\Column(nullable: true)]
    private ?int $orgUnitId = null;

    /** @var Collection<int, ActivityUser> */
    #[ORM\OneToMany(targetEntity: ActivityUser::class, mappedBy: 'activity', cascade: ['persist', 'remove'], orphanRemoval: true)]
    private Collection $assignations;

    /** @var Collection<int, Task> */
    #[ORM\OneToMany(targetEntity: Task::class, mappedBy: 'activity', cascade: ['persist', 'remove'], orphanRemoval: true)]
    #[ORM\OrderBy(['ordre' => 'ASC', 'id' => 'ASC'])]
    private Collection $tasks;

    public function __construct()
    {
        $this->assignations = new ArrayCollection();
        $this->tasks = new ArrayCollection();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getProject(): ?Project
    {
        return $this->project;
    }

    public function setProject(?Project $project): static
    {
        $this->project = $project;

        return $this;
    }

    public function getIntitule(): string
    {
        return $this->intitule;
    }

    public function setIntitule(string $intitule): static
    {
        $this->intitule = $intitule;

        return $this;
    }

    public function getDateDebut(): ?\DateTimeImmutable
    {
        return $this->dateDebut;
    }

    public function setDateDebut(?\DateTimeImmutable $dateDebut): static
    {
        $this->dateDebut = $dateDebut;

        return $this;
    }

    public function getDateFin(): ?\DateTimeImmutable
    {
        return $this->dateFin;
    }

    public function setDateFin(?\DateTimeImmutable $dateFin): static
    {
        $this->dateFin = $dateFin;

        return $this;
    }

    public function getEcheance(): ?\DateTimeImmutable
    {
        return $this->echeance;
    }

    public function setEcheance(?\DateTimeImmutable $echeance): static
    {
        $this->echeance = $echeance;

        return $this;
    }

    public function getStatut(): StatutActivite
    {
        if ($this->avancementPiloteParLesTaches()) {
            $faites = $this->nombreTachesFaites();
            $total = $this->tasks->count();

            return match (true) {
                $faites === $total => StatutActivite::Termine,
                0 === $faites => StatutActivite::NonDemarre,
                default => StatutActivite::EnCours,
            };
        }

        return $this->statut;
    }

    public function setStatut(StatutActivite $statut): static
    {
        $this->statut = $statut;

        return $this;
    }

    public function getAvancement(): int
    {
        return $this->avancement;
    }

    public function setAvancement(int $avancement): static
    {
        $this->avancement = $avancement;

        return $this;
    }

    public function getMotif(): ?string
    {
        return $this->motif;
    }

    public function setMotif(?string $motif): static
    {
        $this->motif = $motif;

        return $this;
    }

    public function getObservations(): ?string
    {
        return $this->observations;
    }

    public function setObservations(?string $observations): static
    {
        $this->observations = $observations;

        return $this;
    }

    public function getSuperviseur(): ?string
    {
        return $this->superviseur;
    }

    public function setSuperviseur(?string $superviseur): static
    {
        $this->superviseur = $superviseur;

        return $this;
    }

    public function getSourceImport(): ?string
    {
        return $this->sourceImport;
    }

    public function setSourceImport(?string $sourceImport): static
    {
        $this->sourceImport = $sourceImport;

        return $this;
    }

    public function getResponsableBrut(): ?string
    {
        return $this->responsableBrut;
    }

    public function setResponsableBrut(?string $responsableBrut): static
    {
        $this->responsableBrut = $responsableBrut;

        return $this;
    }

    public function getArchivedAt(): ?\DateTimeImmutable
    {
        return $this->archivedAt;
    }

    public function setArchivedAt(?\DateTimeImmutable $archivedAt): static
    {
        $this->archivedAt = $archivedAt;

        return $this;
    }

    public function estArchivee(): bool
    {
        return null !== $this->archivedAt;
    }

    public function getArchivedBy(): ?User
    {
        return $this->archivedBy;
    }

    public function setArchivedBy(?User $archivedBy): static
    {
        $this->archivedBy = $archivedBy;

        return $this;
    }

    public function getUpdatedBy(): ?User
    {
        return $this->updatedBy;
    }

    public function setUpdatedBy(?User $updatedBy): static
    {
        $this->updatedBy = $updatedBy;

        return $this;
    }

    public function getDeletedAt(): ?\DateTimeImmutable
    {
        return $this->deletedAt;
    }

    public function setDeletedAt(?\DateTimeImmutable $deletedAt): static
    {
        $this->deletedAt = $deletedAt;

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

    /** @return Collection<int, ActivityUser> */
    public function getAssignations(): Collection
    {
        return $this->assignations;
    }

    public function addAssignation(ActivityUser $assignation): static
    {
        if (!$this->assignations->contains($assignation)) {
            $this->assignations->add($assignation);
            $assignation->setActivity($this);
        }

        return $this;
    }

    public function removeAssignation(ActivityUser $assignation): static
    {
        $this->assignations->removeElement($assignation);

        return $this;
    }

    /** @return list<User> */
    public function getResponsables(): array
    {
        return $this->utilisateursParRole(RoleAssignation::Responsable);
    }

    /** @return list<User> */
    public function getAppuis(): array
    {
        return $this->utilisateursParRole(RoleAssignation::Appui);
    }

    /** @return list<User> */
    private function utilisateursParRole(RoleAssignation $role): array
    {
        $utilisateurs = [];

        foreach ($this->assignations as $assignation) {
            if ($role === $assignation->getRole() && null !== $assignation->getUser()) {
                $utilisateurs[] = $assignation->getUser();
            }
        }

        return $utilisateurs;
    }

    /** Un agent ne peut modifier ses champs que s'il est responsable ou en appui (§3). */
    public function concerne(User $user): bool
    {
        foreach ($this->assignations as $assignation) {
            if ($assignation->getUser()?->getId() === $user->getId()) {
                return true;
            }
        }

        return false;
    }

    /** @return Collection<int, Task> */
    public function getTasks(): Collection
    {
        return $this->tasks;
    }

    public function addTask(Task $task): static
    {
        if (!$this->tasks->contains($task)) {
            $this->tasks->add($task);
            $task->setActivity($this);
        }

        return $this;
    }

    public function removeTask(Task $task): static
    {
        $this->tasks->removeElement($task);

        return $this;
    }

    public function nombreTachesFaites(): int
    {
        $faites = 0;

        foreach ($this->tasks as $task) {
            if ($task->isFait()) {
                ++$faites;
            }
        }

        return $faites;
    }

    /**
     * Dès qu'une activité a au moins une tâche, l'avancement est calculé et la
     * saisie manuelle est fermée (§5).
     */
    public function avancementPiloteParLesTaches(): bool
    {
        return $this->tasks->count() > 0;
    }

    public function avancementCalcule(): int
    {
        $total = $this->tasks->count();

        if (0 === $total) {
            return $this->avancement;
        }

        return (int) round($this->nombreTachesFaites() / $total * 100);
    }

    /**
     * Date qui sert à détecter le retard et à filtrer par période : l'échéance
     * si elle est renseignée, sinon la date de fin (§4.2).
     */
    public function dateReference(): ?\DateTimeImmutable
    {
        return $this->echeance ?? $this->dateFin;
    }

    /** Une activité sans échéance ni date de fin n'est jamais en retard. */
    public function estEnRetard(?\DateTimeImmutable $maintenant = null): bool
    {
        $reference = $this->dateReference();

        if (null === $reference || $this->getStatut()->estClos()) {
            return false;
        }

        $aujourdhui = ($maintenant ?? new \DateTimeImmutable())->setTime(0, 0);

        return $reference->setTime(0, 0) < $aujourdhui;
    }
}
