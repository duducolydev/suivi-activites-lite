<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;

/**
 * Charge utile renvoyée par /api/auth/login et /api/me.
 *
 * Le front s'en sert pour griser les cellules non modifiables et pour
 * basculer « Mes activités » par défaut sur un agent (§4.2).
 */
final class UserPresenter
{
    /** @return array<string, mixed> */
    public function presenter(User $user): array
    {
        return [
            'id' => $user->getId(),
            'nom' => $user->getNom(),
            'prenom' => $user->getPrenom(),
            'nomComplet' => $user->getNomComplet(),
            'email' => $user->getEmail(),
            'matricule' => $user->getMatricule(),
            'fonction' => $user->getFonction(),
            'role' => $user->getRole()->value,
            'estGestionnaire' => $user->estGestionnaire(),
            'mustChangePassword' => $user->isMustChangePassword(),
            'aVerifier' => $user->isAVerifier(),
        ];
    }
}
