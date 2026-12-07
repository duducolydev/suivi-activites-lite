<?php

declare(strict_types=1);

namespace App\Doctrine;

use App\Entity\Activity;
use App\Entity\ActivityLog;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\Events;
use Symfony\Bundle\SecurityBundle\Security;

/**
 * Alimente activity_logs depuis le changeset de l'UnitOfWork (§8).
 *
 * Écrire le journal ici plutôt que dans les contrôleurs garantit qu'aucune
 * modification ne passe à la trappe, quel que soit le chemin emprunté
 * (PATCH d'un champ, archivage en masse, restauration).
 */
#[AsDoctrineListener(event: Events::onFlush)]
final class ActivityLogListener
{
    /**
     * Champs suivis, avec le libellé affiché dans la fenêtre « Historique ».
     *
     * updatedAt et updatedBy sont volontairement absents : ce sont des
     * conséquences de la modification, pas la modification elle-même.
     *
     * @var array<string, string>
     */
    private const CHAMPS_SUIVIS = [
        'intitule' => 'Activité',
        'project' => 'Projet',
        'dateDebut' => 'Date de début',
        'dateFin' => 'Date de fin',
        'echeance' => 'Échéance',
        'statut' => 'Statut',
        'avancement' => 'Avancement %',
        'motif' => 'Motif',
        'observations' => 'Observations',
        'superviseur' => 'Supervision',
        'archivedAt' => 'Archivage',
        'deletedAt' => 'Suppression',
    ];

    public function __construct(
        private readonly Security $security,
    ) {
    }

    public function onFlush(OnFlushEventArgs $args): void
    {
        $em = $args->getObjectManager();
        $uow = $em->getUnitOfWork();
        $auteur = $this->auteurCourant();
        $metadata = $em->getClassMetadata(ActivityLog::class);

        foreach ($uow->getScheduledEntityUpdates() as $entite) {
            if (!$entite instanceof Activity) {
                continue;
            }

            foreach ($uow->getEntityChangeSet($entite) as $champ => [$avant, $apres]) {
                if (!isset(self::CHAMPS_SUIVIS[$champ])) {
                    continue;
                }

                $ancienne = $this->formater($avant);
                $nouvelle = $this->formater($apres);

                if ($ancienne === $nouvelle) {
                    continue;
                }

                $log = (new ActivityLog())
                    ->setActivity($entite)
                    ->setUser($auteur)
                    ->setChamp(self::CHAMPS_SUIVIS[$champ])
                    ->setAncienneValeur($ancienne)
                    ->setNouvelleValeur($nouvelle);

                $em->persist($log);
                // Obligatoire : on persiste pendant le flush en cours.
                $uow->computeChangeSet($metadata, $log);
            }
        }
    }

    private function auteurCourant(): ?User
    {
        $utilisateur = $this->security->getUser();

        // Null en contexte console : import, archivage en masse.
        return $utilisateur instanceof User ? $utilisateur : null;
    }

    private function formater(mixed $valeur): ?string
    {
        return match (true) {
            null === $valeur => null,
            $valeur instanceof \DateTimeInterface => $valeur->format('Y-m-d'),
            $valeur instanceof \BackedEnum => (string) $valeur->value,
            $valeur instanceof User => $valeur->getNomComplet(),
            \is_bool($valeur) => $valeur ? 'oui' : 'non',
            \is_object($valeur) => method_exists($valeur, '__toString') ? (string) $valeur : $valeur::class,
            default => (string) $valeur,
        };
    }
}
