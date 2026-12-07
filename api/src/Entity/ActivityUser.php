<?php

declare(strict_types=1);

namespace App\Entity;

use App\Enum\RoleAssignation;
use Doctrine\ORM\Mapping as ORM;

/**
 * Rattachement d'un agent à une activité, en responsable ou en appui.
 *
 * Clé primaire de substitution plutôt que composite : le rôle fait partie de
 * l'identité métier (un agent pourrait être cité deux fois), mais une colonne
 * enum dans une clé composite complique inutilement le mapping Doctrine.
 */
#[ORM\Entity]
#[ORM\Table(name: 'activity_user')]
#[ORM\UniqueConstraint(name: 'uniq_activity_user_role', columns: ['activity_id', 'user_id', 'role'])]
class ActivityUser
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(targetEntity: Activity::class, inversedBy: 'assignations')]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Activity $activity = null;

    #[ORM\ManyToOne(targetEntity: User::class)]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?User $user = null;

    #[ORM\Column(length: 20, enumType: RoleAssignation::class)]
    private RoleAssignation $role = RoleAssignation::Responsable;

    public function __construct(
        ?User $user = null,
        RoleAssignation $role = RoleAssignation::Responsable,
    ) {
        $this->user = $user;
        $this->role = $role;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getActivity(): ?Activity
    {
        return $this->activity;
    }

    public function setActivity(?Activity $activity): static
    {
        $this->activity = $activity;

        return $this;
    }

    public function getUser(): ?User
    {
        return $this->user;
    }

    public function setUser(?User $user): static
    {
        $this->user = $user;

        return $this;
    }

    public function getRole(): RoleAssignation
    {
        return $this->role;
    }

    public function setRole(RoleAssignation $role): static
    {
        $this->role = $role;

        return $this;
    }
}
