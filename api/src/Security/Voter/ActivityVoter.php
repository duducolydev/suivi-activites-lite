<?php

declare(strict_types=1);

namespace App\Security\Voter;

use App\Entity\Activity;
use App\Entity\User;
use App\Enum\ChampActivite;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * Droits sur une activité, champ par champ (§3).
 *
 * C'est l'équivalent d'une Policy Laravel, à ceci près que l'attribut porte le
 * champ visé : le PATCH peut ainsi accepter `statut` et refuser `dateFin` dans
 * la même requête.
 *
 * @extends Voter<string, Activity>
 */
final class ActivityVoter extends Voter
{
    public const VOIR = 'ACTIVITY_VOIR';
    public const ARCHIVER = 'ACTIVITY_ARCHIVER';
    public const SUPPRIMER = 'ACTIVITY_SUPPRIMER';
    public const GERER_TACHES = 'ACTIVITY_GERER_TACHES';

    protected function supports(string $attribute, mixed $subject): bool
    {
        if (!$subject instanceof Activity) {
            return false;
        }

        return \in_array($attribute, [self::VOIR, self::ARCHIVER, self::SUPPRIMER, self::GERER_TACHES], true)
            || null !== $this->champ($attribute);
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $utilisateur = $token->getUser();

        if (!$utilisateur instanceof User || !$utilisateur->isActif()) {
            return false;
        }

        \assert($subject instanceof Activity);

        // Tout le monde voit tout, en lecture (§3).
        if (self::VOIR === $attribute) {
            return true;
        }

        $gestionnaire = $utilisateur->estGestionnaire();

        if (\in_array($attribute, [self::ARCHIVER, self::SUPPRIMER], true)) {
            return $gestionnaire;
        }

        // Les archives sont en lecture seule, y compris pour un gestionnaire :
        // il doit restaurer l'activité avant de la modifier (§7).
        if ($subject->estArchivee()) {
            return false;
        }

        if (self::GERER_TACHES === $attribute) {
            return $gestionnaire || $subject->concerne($utilisateur);
        }

        $champ = $this->champ($attribute);

        if (null === $champ) {
            return false;
        }

        // Avec au moins une tâche, l'avancement est calculé : plus personne ne
        // le saisit à la main (§5).
        if (ChampActivite::Avancement === $champ && $subject->avancementPiloteParLesTaches()) {
            return false;
        }

        if ($champ->reserveAuGestionnaire()) {
            return $gestionnaire;
        }

        return $gestionnaire || $subject->concerne($utilisateur);
    }

    private function champ(string $attribute): ?ChampActivite
    {
        if (!str_starts_with($attribute, 'EDIT_')) {
            return null;
        }

        return ChampActivite::depuisNom(substr($attribute, \strlen('EDIT_')));
    }
}
