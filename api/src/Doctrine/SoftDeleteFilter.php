<?php

declare(strict_types=1);

namespace App\Doctrine;

use App\Entity\SoftDeletable;
use Doctrine\ORM\Mapping\ClassMetadata;
use Doctrine\ORM\Query\Filter\SQLFilter;

/**
 * Masque les lignes supprimées logiquement.
 *
 * Doctrine n'a pas de soft delete intégré : ce filtre tient le rôle du
 * SoftDeletes d'Eloquent. Il est activé par défaut (doctrine.yaml) et peut
 * être désactivé explicitement pour une requête d'administration :
 *
 *     $em->getFilters()->disable('soft_delete');
 */
final class SoftDeleteFilter extends SQLFilter
{
    public function addFilterConstraint(ClassMetadata $targetEntity, string $targetTableAlias): string
    {
        if (!$targetEntity->getReflectionClass()->implementsInterface(SoftDeletable::class)) {
            return '';
        }

        // Les entités SoftDeletable mappent toutes deleted_at.
        $colonne = $targetEntity->getColumnName('deletedAt');

        return \sprintf('%s.%s IS NULL', $targetTableAlias, $colonne);
    }
}
