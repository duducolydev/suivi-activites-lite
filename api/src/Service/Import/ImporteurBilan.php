<?php

declare(strict_types=1);

namespace App\Service\Import;

use App\Entity\Activity;
use App\Entity\ActivityUser;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\RoleAssignation;
use App\Enum\StatutActivite;
use App\Repository\ActivityRepository;
use App\Repository\ProjectRepository;
use Doctrine\ORM\EntityManagerInterface;

/**
 * Orchestration de l'import (§12).
 *
 * Idempotent : une activité est identifiée par le triplet
 * (source, projet, intitulé). Relancer la commande ne crée pas de doublon,
 * ce qui permet de corriger la table d'alias et de rejouer.
 */
final class ImporteurBilan
{
    /** @var array<string, Project> */
    private array $projets = [];

    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly ProjectRepository $depotProjets,
        private readonly ActivityRepository $depotActivites,
        private readonly LecteurBilan $lecteur,
        private readonly NormalisateurResponsable $normalisateur,
        private readonly RegistreAgents $registre,
    ) {
    }

    public function importer(
        string $cheminClasseur,
        string $cheminAnnuaire,
        string $emailAdmin,
        string $motDePasseAdmin,
        string $motDePasseProvisoire,
    ): RapportImport {
        $rapport = new RapportImport();

        $this->registre->chargerExistants();
        $admin = $this->registre->assurerAdministrateur($emailAdmin, $motDePasseAdmin);
        $this->registre->chargerAnnuaire($cheminAnnuaire, $motDePasseProvisoire, $rapport);

        foreach ($this->depotProjets->findAll() as $projet) {
            $this->projets[NormalisateurNom::cle($projet->getNom())] = $projet;
        }

        // S2 : les activités actives.
        $this->importerLignes(
            $this->lecteur->lireFeuilleS2($cheminClasseur, $rapport),
            $rapport,
            $motDePasseProvisoire,
            archiviste: null,
        );

        // S1 : importée puis archivée d'office (§12.2).
        $this->importerLignes(
            $this->lecteur->lireFeuilleS1($cheminClasseur, $rapport),
            $rapport,
            $motDePasseProvisoire,
            archiviste: $admin,
        );

        $this->em->flush();

        return $rapport;
    }

    /**
     * @param list<LigneBilan> $lignes
     */
    private function importerLignes(
        array $lignes,
        RapportImport $rapport,
        string $motDePasseProvisoire,
        ?User $archiviste,
    ): void {
        $maintenant = new \DateTimeImmutable();

        foreach ($lignes as $ligne) {
            $projet = $this->projet($ligne->projet);

            if ($this->dejaImportee($ligne, $projet)) {
                $rapport->incrementer('activites_deja_presentes');

                continue;
            }

            $statut = StatutActivite::depuisLibelle($ligne->statutBrut);

            if (null === $statut) {
                $statut = StatutActivite::ARenseigner;

                if (null !== $ligne->statutBrut) {
                    $rapport->alerter(\sprintf(
                        '%s ligne %d : statut « %s » inconnu, ramené à « %s ».',
                        $ligne->source,
                        $ligne->numeroLigne,
                        $ligne->statutBrut,
                        StatutActivite::ARenseigner->value,
                    ));
                }

                $rapport->incrementer('statut_a_renseigner');
            }

            $analyse = $this->normalisateur->analyser($ligne->responsableBrut);
            $observations = $this->observations($ligne->observations, $analyse['unites']);

            $activite = new Activity();
            $activite
                ->setProject($projet)
                ->setIntitule($ligne->intitule)
                ->setDateDebut($ligne->dateDebut)
                ->setDateFin($ligne->dateFin)
                ->setEcheance($ligne->echeance)
                ->setStatut($statut)
                ->setAvancement($statut->avancementParDefaut())
                ->setObservations($observations)
                ->setResponsableBrut($this->tronquer($ligne->responsableBrut))
                ->setSourceImport($ligne->source);

            if (null !== $archiviste) {
                $activite
                    ->setArchivedAt($maintenant)
                    ->setArchivedBy($archiviste);
            }

            // Première personne citée : responsable. Les suivantes : appui (§12.4).
            foreach (array_values($analyse['personnes']) as $rang => $nom) {
                $agent = $this->registre->resoudre(
                    $nom,
                    $analyse['matricules'][$nom] ?? null,
                    $motDePasseProvisoire,
                    $rapport,
                );

                $activite->addAssignation(new ActivityUser(
                    $agent,
                    0 === $rang ? RoleAssignation::Responsable : RoleAssignation::Appui,
                ));
            }

            if ([] === $analyse['personnes']) {
                $rapport->incrementer('activites_sans_responsable');
            }

            if ([] !== $analyse['unites']) {
                $rapport->incrementer('unites_reportees');
            }

            if (null === $ligne->echeance) {
                $rapport->incrementer('sans_echeance');
            }

            $this->em->persist($activite);
            $rapport->incrementer(null === $archiviste ? 'activites_actives' : 'activites_archivees');
            $rapport->incrementer('activites_importees');
        }

        $this->em->flush();
    }

    private function projet(string $nom): Project
    {
        $cle = NormalisateurNom::cle($nom);

        if (!isset($this->projets[$cle])) {
            $projet = new Project($nom);
            $this->em->persist($projet);
            $this->projets[$cle] = $projet;
        }

        return $this->projets[$cle];
    }

    /** Clé naturelle : (source, projet, intitulé). */
    private function dejaImportee(LigneBilan $ligne, Project $projet): bool
    {
        if (null === $projet->getId()) {
            return false;
        }

        return null !== $this->depotActivites->findOneBy([
            'sourceImport' => $ligne->source,
            'project' => $projet,
            'intitule' => $ligne->intitule,
        ]);
    }

    /**
     * Les sigles de bureau ne sont pas des personnes : on les reporte en
     * observation (§12.4, règle 4).
     *
     * @param list<string> $unites
     */
    private function observations(?string $observations, array $unites): ?string
    {
        if ([] === $unites) {
            return $observations;
        }

        $mention = \sprintf('Unités concernées : %s.', implode(', ', $unites));

        return null === $observations || '' === $observations
            ? $mention
            : $observations."\n".$mention;
    }

    private function tronquer(?string $valeur): ?string
    {
        if (null === $valeur) {
            return null;
        }

        return mb_substr($valeur, 0, 255);
    }
}
