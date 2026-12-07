<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Lien entre un agent et une activité.
 *
 * Le classeur n'a plus de colonne « Appui » : à l'import, la première personne
 * citée dans la cellule Responsable est « responsable », les suivantes « appui »
 * (§12.4 du brief).
 */
enum RoleAssignation: string
{
    case Responsable = 'responsable';
    case Appui = 'appui';
}
