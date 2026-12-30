<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Activity;
use App\Entity\Project;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Activity>
 */
class ActivityRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Activity::class);
    }

    /**
     * Toutes les données de la grille en une requête (§11) : ~160 lignes
     * actives, pas de pagination côté serveur.
     *
     * @return list<Activity>
     */
    public function findPourGrille(bool $archivees = false): array
    {
        $qb = $this->createQueryBuilder('a')
            ->addSelect('p', 'assignations', 'agent', 'taches')
            ->join('a.project', 'p')
            ->leftJoin('a.assignations', 'assignations')
            ->leftJoin('assignations.user', 'agent')
            ->leftJoin('a.tasks', 'taches')
            ->orderBy('p.nom', 'ASC')
            ->addOrderBy('a.id', 'ASC');

        $qb->andWhere($archivees ? 'a.archivedAt IS NOT NULL' : 'a.archivedAt IS NULL');

        return $qb->getQuery()->getResult();
    }

    public function compterActives(): int
    {
        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->andWhere('a.archivedAt IS NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function compterArchivees(): int
    {
        return (int) $this->createQueryBuilder('a')
            ->select('COUNT(a.id)')
            ->andWhere('a.archivedAt IS NOT NULL')
            ->getQuery()
            ->getSingleScalarResult();
    }

    public function compterParProjet(Project $projet): int
    {
        $filtres = $this->getEntityManager()->getFilters();
        $filtreSuppressionActive = $filtres->isEnabled('soft_delete');

        if ($filtreSuppressionActive) {
            $filtres->disable('soft_delete');
        }

        try {
            return (int) $this->createQueryBuilder('a')
                ->select('COUNT(a.id)')
                ->andWhere('a.project = :projet')
                ->setParameter('projet', $projet)
                ->getQuery()
                ->getSingleScalarResult();
        } finally {
            if ($filtreSuppressionActive) {
                $filtres->enable('soft_delete');
            }
        }
    }
}
