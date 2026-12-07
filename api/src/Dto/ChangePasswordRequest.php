<?php

declare(strict_types=1);

namespace App\Dto;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * #[MapRequestPayload] valide ce DTO et renvoie un 422 avec la liste des
 * champs fautifs sans code de validation à écrire dans le contrôleur.
 */
final class ChangePasswordRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'Le mot de passe actuel est obligatoire.')]
        public readonly string $motDePasseActuel = '',

        #[Assert\NotBlank(message: 'Le nouveau mot de passe est obligatoire.')]
        #[Assert\Length(
            min: 10,
            minMessage: 'Le nouveau mot de passe doit faire au moins {{ limit }} caractères.',
            max: 4096,
        )]
        public readonly string $nouveauMotDePasse = '',
    ) {
    }
}
