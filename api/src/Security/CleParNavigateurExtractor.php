<?php

declare(strict_types=1);

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Http\AccessToken\AccessTokenExtractorInterface;

/**
 * Lit la clé de partage dans le mot de passe HTTP Basic.
 *
 * Un navigateur ne sait pas envoyer « Bearer » depuis la barre d'adresse,
 * mais il ouvre de lui-même une fenêtre de connexion en Basic. La clé reste
 * ainsi hors de l'URL, donc hors des journaux. L'identifiant est ignoré.
 */
final class CleParNavigateurExtractor implements AccessTokenExtractorInterface
{
    public function extractAccessToken(Request $request): ?string
    {
        $cle = trim((string) $request->getPassword());

        return '' === $cle ? null : $cle;
    }
}
