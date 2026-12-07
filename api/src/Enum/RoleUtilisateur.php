<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Les deux seuls rôles de la V1 (§3 du brief).
 */
enum RoleUtilisateur: string
{
    case Agent = 'agent';
    case Gestionnaire = 'gestionnaire';

    /** Rôle Symfony correspondant, utilisé par le pare-feu et les Voters. */
    public function roleSecurity(): string
    {
        return match ($this) {
            self::Agent => 'ROLE_AGENT',
            self::Gestionnaire => 'ROLE_GESTIONNAIRE',
        };
    }

    public function libelle(): string
    {
        return match ($this) {
            self::Agent => 'Agent',
            self::Gestionnaire => 'Gestionnaire',
        };
    }
}
