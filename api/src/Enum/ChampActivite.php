<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Champs modifiables d'une activité, et à qui ils appartiennent (§3 et §15).
 *
 * Source unique de vérité : le Voter, le contrôleur PATCH et la charge utile
 * envoyée au front s'appuient tous sur cette énumération. Ajouter un champ
 * modifiable se fait ici et nulle part ailleurs.
 */
enum ChampActivite: string
{
    // Modifiables par l'agent concerné (responsable ou appui) et par le gestionnaire.
    case Statut = 'statut';
    case Avancement = 'avancement';
    case Echeance = 'echeance';
    case Motif = 'motif';
    case Observations = 'observations';

    // Réservés au gestionnaire.
    case Intitule = 'intitule';
    case ProjetId = 'projetId';
    case DateDebut = 'dateDebut';
    case DateFin = 'dateFin';
    case Superviseur = 'superviseur';
    case Responsables = 'responsables';
    case Appuis = 'appuis';

    /** Attribut passé au Voter, par exemple « EDIT_statut ». */
    public function attribut(): string
    {
        return 'EDIT_'.$this->value;
    }

    /**
     * Les dates de début et de fin viennent de la planification : un agent ne
     * les touche pas, même sur ses propres activités (décision 3 du §15).
     */
    public function reserveAuGestionnaire(): bool
    {
        return match ($this) {
            self::Statut, self::Avancement, self::Echeance, self::Motif, self::Observations => false,
            self::Intitule, self::ProjetId, self::DateDebut, self::DateFin,
            self::Superviseur, self::Responsables, self::Appuis => true,
        };
    }

    public static function depuisNom(string $nom): ?self
    {
        return self::tryFrom($nom);
    }

    /** @return list<string> */
    public static function noms(): array
    {
        return array_map(static fn (self $c): string => $c->value, self::cases());
    }
}
