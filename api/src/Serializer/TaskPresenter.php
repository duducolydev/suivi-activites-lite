<?php

declare(strict_types=1);

namespace App\Serializer;

use App\Entity\Task;

final class TaskPresenter
{
    /** @return array<string, mixed> */
    public function presenter(Task $tache): array
    {
        $assigne = $tache->getAssignee();

        return [
            'id' => $tache->getId(),
            'intitule' => $tache->getIntitule(),
            'fait' => $tache->isFait(),
            'echeance' => $tache->getEcheance()?->format('Y-m-d'),
            'assigne' => null === $assigne ? null : [
                'id' => $assigne->getId(),
                'nomComplet' => $assigne->getNomComplet(),
            ],
            'ordre' => $tache->getOrdre(),
        ];
    }

    /**
     * @param iterable<Task> $taches
     *
     * @return list<array<string, mixed>>
     */
    public function presenterPlusieurs(iterable $taches): array
    {
        $presentees = [];

        foreach ($taches as $tache) {
            $presentees[] = $this->presenter($tache);
        }

        return $presentees;
    }
}
