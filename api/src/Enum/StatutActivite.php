<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Statuts repris du classeur « Bilan_Activités_DI_13Nov_2026.xlsx ».
 *
 * « En attente » et « Abandonné » du brief d'origine ne sont pas implémentés
 * en V1 (décision du 01/12/2026, §15). La colonne en base est un VARCHAR :
 * en ajouter un plus tard ne demandera aucune migration de type.
 */
enum StatutActivite: string
{
    case NonDemarre = 'Non démarré';
    case EnCours = 'En cours';
    case Termine = 'Terminé';
    case ARenseigner = 'À renseigner';

    /** Statut considéré comme clos : exclu du calcul de retard. */
    public function estClos(): bool
    {
        return $this === self::Termine;
    }

    /** Avancement implicite à l'import, le classeur ne portant aucun pourcentage. */
    public function avancementParDefaut(): int
    {
        return $this === self::Termine ? 100 : 0;
    }

    /** @return list<string> */
    public static function valeurs(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }

    /**
     * Tolère les variantes rencontrées dans les fiches successives.
     * Renvoie null si la valeur est vide ou inconnue : l'appelant décide.
     */
    public static function depuisLibelle(?string $libelle): ?self
    {
        $normalise = mb_strtolower(trim((string) $libelle));

        if ('' === $normalise) {
            return null;
        }

        return match ($normalise) {
            'non démarré', 'non demarre', 'non entamé', 'non entame' => self::NonDemarre,
            'en cours' => self::EnCours,
            'terminé', 'termine' => self::Termine,
            'à renseigner', 'a renseigner' => self::ARenseigner,
            default => null,
        };
    }
}
