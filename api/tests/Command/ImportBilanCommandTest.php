<?php

declare(strict_types=1);

namespace App\Tests\Command;

use App\Entity\Activity;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\RoleAssignation;
use App\Enum\RoleUtilisateur;
use App\Enum\StatutActivite;
use App\Repository\ActivityRepository;
use App\Repository\ProjectRepository;
use App\Repository\UserRepository;
use App\Tests\RecreeLeSchema;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Critère d'acceptation 8 du §13, et verrou sur tout le §12.
 *
 * Ce test lit le vrai classeur et le vrai annuaire : c'est la seule façon de
 * garantir que la propagation des cellules fusionnées, la bannière de section,
 * les dates illisibles et la table d'alias tiennent ensemble.
 */
final class ImportBilanCommandTest extends KernelTestCase
{
    use RecreeLeSchema;

    private EntityManagerInterface $em;
    private CommandTester $commande;

    protected function setUp(): void
    {
        self::bootKernel();
        $conteneur = static::getContainer();
        $this->em = $conteneur->get(EntityManagerInterface::class);

        $this->recreerLeSchema($this->em);

        $application = new Application(self::$kernel);
        $this->commande = new CommandTester($application->find('app:import:bilan'));
    }

    private function importer(): string
    {
        $this->commande->execute([]);
        $this->commande->assertCommandIsSuccessful();

        return $this->commande->getDisplay();
    }

    private function comptes(): UserRepository
    {
        return static::getContainer()->get(UserRepository::class);
    }

    private function projets(): ProjectRepository
    {
        return static::getContainer()->get(ProjectRepository::class);
    }

    private function activites(): ActivityRepository
    {
        return static::getContainer()->get(ActivityRepository::class);
    }

    public function testLesVolumesAttendus(): void
    {
        $this->importer();

        // 27 de l'annuaire + 7 trouvés dans le classeur + l'administrateur.
        self::assertCount(35, $this->comptes()->findAll(), 'comptes');
        // 44 projets de S2 + « S1 2026 ».
        self::assertCount(45, $this->projets()->findAll(), 'projets');
        self::assertSame(159, $this->activites()->compterActives(), 'actives');
        self::assertSame(55, $this->activites()->compterArchivees(), 'archivées');
    }

    public function testLesCinqChefsSontGestionnaires(): void
    {
        $this->importer();

        $gestionnaires = array_map(
            static fn (User $u): string => $u->getNomComplet(),
            $this->comptes()->findBy(['role' => RoleUtilisateur::Gestionnaire]),
        );

        foreach ([
            'Oumar FALL',
            'Bourama MANE',
            'Baye Demba DIACK',
            'Massogui CISSE',
            'Moussa SOUNG',
        ] as $chef) {
            self::assertContains($chef, $gestionnaires, $chef);
        }

        // Les 5 chefs plus le compte administrateur.
        self::assertCount(6, $gestionnaires);
    }

    public function testTousLesComptesImportesSontAVerifier(): void
    {
        $this->importer();

        $aVerifier = $this->comptes()->count(['aVerifier' => true]);

        // Tous sauf l'administrateur, créé depuis le .env.
        self::assertSame(34, $aVerifier);
        self::assertSame(35, $this->comptes()->count(['mustChangePassword' => true]));
    }

    /** §12.4 : les variantes d'orthographe convergent vers un seul compte. */
    public function testLesVariantesDOrthographeSontFusionnees(): void
    {
        $this->importer();

        foreach (['Doudoud Coly', 'Doudou Coly', 'Mouhamed MBENGUE', 'Houleye DIALLO'] as $variante) {
            self::assertNull(
                $this->comptes()->findOneBy(['nom' => mb_strtoupper($variante)]),
                \sprintf('« %s » ne doit pas avoir son propre compte', $variante),
            );
        }

        $doudou = $this->comptes()->findOneBy(['prenom' => 'Doudou', 'nom' => 'COLY']);
        self::assertInstanceOf(User::class, $doudou);
        self::assertSame('P7519', $doudou->getMatricule(), 'matricule extrait des crochets');

        // Toutes les graphies de Doudou COLY sont rattachées au même compte.
        self::assertSame(21, $this->compterAssignations($doudou));
    }

    public function testLesSeptPersonnesHorsAnnuaireSontCreees(): void
    {
        $this->importer();

        foreach ([
            'Houleymatou DIALLO',
            'Maimouna Dia',
            'Bouna DRAME',
            'Jean Paul Moussa',
            'Moustapha MBENGUE',
            'Aliou B NGOM',
            'Abdourahmane',
        ] as $nomComplet) {
            self::assertNotNull(
                $this->trouverParNomComplet($nomComplet),
                \sprintf('compte « %s » attendu', $nomComplet),
            );
        }
    }

    public function testLesEmailsSontDesPlaceholdersUniques(): void
    {
        $this->importer();

        $emails = array_map(
            static fn (User $u): string => $u->getEmail(),
            $this->comptes()->findAll(),
        );

        self::assertCount(\count($emails), array_unique($emails), 'aucun doublon');

        foreach ($emails as $email) {
            if ('admin@ansd.test' === $email) {
                continue;
            }

            self::assertStringEndsWith('@ansd.sn', $email);
        }

        self::assertNotNull($this->comptes()->findOneByEmail('cheikh-souleymane.badiane@ansd.sn'));
    }

    /** §12.2 : la feuille S1 arrive archivée d'office. */
    public function testLaFeuilleS1EstImporteePuisArchivee(): void
    {
        $this->importer();

        $s1 = $this->activites()->findBy(['sourceImport' => 'S1 2026']);
        self::assertCount(55, $s1);

        foreach ($s1 as $activite) {
            self::assertTrue($activite->estArchivee(), $activite->getIntitule());
            self::assertSame('S1 2026', $activite->getProject()?->getNom());
        }
    }

    /** §12.1 : la bannière de la ligne 151 n'est pas une activité. */
    public function testLaBanniereDeSectionNEstPasImportee(): void
    {
        $sortie = $this->importer();

        self::assertStringContainsString('ENQUÊTES ET AUTRES ACTIVITES EN COURS', $sortie);
        self::assertNull(
            $this->activites()->findOneBy(['intitule' => 'ENQUÊTES ET AUTRES ACTIVITES EN COURS']),
        );
        self::assertNull(
            $this->projets()->findOneByNom('ENQUÊTES ET AUTRES ACTIVITES EN COURS'),
        );
    }

    /** §12.1 : la ligne « Enquete peche » porte « ????? » en date de fin. */
    public function testUneDateIllisibleDevientNull(): void
    {
        $sortie = $this->importer();

        self::assertStringContainsString('date illisible', $sortie);

        $peche = $this->activites()->findOneBy(['intitule' => 'Enquete peche']);
        self::assertInstanceOf(Activity::class, $peche);
        self::assertNull($peche->getDateFin());
    }

    /** §12.1 : les cellules Projet fusionnées sont propagées vers le bas. */
    public function testLesCellulesProjetFusionneesSontPropagees(): void
    {
        $this->importer();

        $sengec = $this->projets()->findOneByNom('SENGEC');
        self::assertInstanceOf(Project::class, $sengec);
        self::assertCount(
            10,
            $this->activites()->findBy(['project' => $sengec]),
            'les 10 lignes du bloc SENGEC doivent porter le projet',
        );
    }

    public function testLaRepartitionDesStatutsDeS2(): void
    {
        $this->importer();

        $compter = fn (StatutActivite $statut): int => \count(
            $this->activites()->findBy(['sourceImport' => 'S2 2026', 'statut' => $statut]),
        );

        self::assertSame(72, $compter(StatutActivite::Termine));
        self::assertSame(55, $compter(StatutActivite::EnCours));
        self::assertSame(32, $compter(StatutActivite::NonDemarre));
    }

    public function testLAvancementSuitLeStatut(): void
    {
        $this->importer();

        foreach ($this->activites()->findBy(['statut' => StatutActivite::Termine]) as $activite) {
            self::assertSame(100, $activite->getAvancement());
        }

        foreach ($this->activites()->findBy(['statut' => StatutActivite::NonDemarre]) as $activite) {
            self::assertSame(0, $activite->getAvancement());
        }
    }

    /** §12.4 règle 4 : les sigles de bureau ne sont pas des personnes. */
    public function testLesSiglesDeBureauPartentEnObservation(): void
    {
        $this->importer();

        $vulnerabilites = $this->activites()->findOneBy(['intitule' => 'PHP, KENEL']);
        self::assertInstanceOf(Activity::class, $vulnerabilites);

        self::assertCount(0, $vulnerabilites->getAssignations(), 'aucun responsable');
        self::assertStringContainsString(
            'BARI, BTDE, BDSI',
            (string) $vulnerabilites->getObservations(),
        );

        foreach (['BARI', 'BTDE', 'BDSI'] as $sigle) {
            self::assertNull($this->comptes()->findOneBy(['nom' => $sigle]));
        }
    }

    public function testLesChiffresAnnoncesDansLeBrief(): void
    {
        $this->importer();

        $sansEcheance = \count(
            array_filter(
                $this->activites()->findAll(),
                static fn (Activity $a): bool => null === $a->getEcheance(),
            ),
        );
        self::assertSame(193, $sansEcheance, '193 activités sans échéance');

        $sansResponsable = \count(
            array_filter(
                $this->activites()->findAll(),
                static fn (Activity $a): bool => 0 === $a->getAssignations()->count(),
            ),
        );
        self::assertSame(13, $sansResponsable, '13 activités sans responsable');
    }

    /** Premier cité responsable, suivants en appui (§12.4 règle 2). */
    public function testLePremierCiteEstResponsableEtLesSuivantsEnAppui(): void
    {
        $this->importer();

        $migration = $this->activites()->findOneBy([
            'responsableBrut' => 'Aminata NGOM & Moussa & Papa Babacar',
        ]);
        self::assertInstanceOf(Activity::class, $migration);

        self::assertSame(
            ['Aminata NGOM'],
            array_map(
                static fn (User $u): string => $u->getNomComplet(),
                $migration->getResponsables(),
            ),
        );

        $appuis = array_map(
            static fn (User $u): string => $u->getNomComplet(),
            $migration->getAppuis(),
        );
        sort($appuis);
        self::assertSame(['Moussa SOUNG', 'Pape Babacar DIOP'], $appuis);
    }

    public function testLeTexteBrutDuClasseurEstConserve(): void
    {
        $this->importer();

        $avecBrut = \count(
            array_filter(
                $this->activites()->findAll(),
                static fn (Activity $a): bool => null !== $a->getResponsableBrut(),
            ),
        );

        // 214 activités moins celles dont la cellule Responsable était vide.
        self::assertGreaterThan(190, $avecBrut);
    }

    /** La commande est relançable : pas de doublon à la seconde exécution. */
    public function testLImportEstIdempotent(): void
    {
        $this->importer();
        $sortie = $this->importer();

        self::assertCount(35, $this->comptes()->findAll());
        self::assertCount(45, $this->projets()->findAll());
        self::assertSame(159, $this->activites()->compterActives());
        self::assertSame(55, $this->activites()->compterArchivees());
        self::assertStringContainsString('214', $sortie, '214 activités déjà présentes');
    }

    private function trouverParNomComplet(string $nomComplet): ?User
    {
        foreach ($this->comptes()->findAll() as $compte) {
            if ($compte->getNomComplet() === $nomComplet) {
                return $compte;
            }
        }

        return null;
    }

    private function compterAssignations(User $utilisateur): int
    {
        return (int) $this->em
            ->createQuery(
                'SELECT COUNT(au.id) FROM App\Entity\ActivityUser au WHERE au.user = :user',
            )
            ->setParameter('user', $utilisateur)
            ->getSingleScalarResult();
    }
}
