<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Activity;
use App\Entity\ActivityUser;
use App\Entity\Project;
use App\Entity\User;
use App\Enum\RoleAssignation;
use App\Enum\RoleUtilisateur;
use App\Enum\StatutActivite;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

/**
 * Socle des tests d'API : schéma recréé et jeu de données minimal.
 *
 * On ne rejoue pas l'import du classeur dans les tests — trop lent et trop
 * dépendant d'un fichier. Les cas de l'import ont leurs propres tests
 * unitaires.
 */
abstract class ScenarioWebTestCase extends WebTestCase
{
    use RecreeLeSchema;

    protected KernelBrowser $client;
    protected EntityManagerInterface $em;

    protected User $agent;
    protected User $autreAgent;
    protected User $gestionnaire;
    protected Activity $activiteDeLAgent;
    protected Activity $activiteDUnAutre;
    protected Activity $activiteArchivee;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->em = static::getContainer()->get(EntityManagerInterface::class);

        $this->recreerLeSchema($this->em);
        $this->chargerJeuDeDonnees();
    }

    private function chargerJeuDeDonnees(): void
    {
        $projet = new Project('ETTU ANSD');
        $autreProjet = new Project('SENGEC');
        $this->em->persist($projet);
        $this->em->persist($autreProjet);

        $this->agent = $this->creerUtilisateur('Doudou', 'COLY', 'doudou.coly@ansd.test', RoleUtilisateur::Agent);
        $this->autreAgent = $this->creerUtilisateur('Moussa', 'SOUNG', 'moussa.soung@ansd.test', RoleUtilisateur::Agent);
        $this->gestionnaire = $this->creerUtilisateur('Bourama', 'MANE', 'bourama.mane@ansd.test', RoleUtilisateur::Gestionnaire);

        $this->activiteDeLAgent = $this->creerActivite($projet, 'Activité dont je suis responsable', $this->agent);
        $this->activiteDUnAutre = $this->creerActivite($projet, "Activité d'un collègue", $this->autreAgent);

        $this->activiteArchivee = $this->creerActivite($autreProjet, 'Activité archivée', $this->agent);
        $this->activiteArchivee
            ->setArchivedAt(new \DateTimeImmutable())
            ->setArchivedBy($this->gestionnaire);

        $this->em->flush();
    }

    private function creerUtilisateur(
        string $prenom,
        string $nom,
        string $email,
        RoleUtilisateur $role,
    ): User {
        $utilisateur = new User();
        $utilisateur
            ->setPrenom($prenom)
            ->setNom($nom)
            ->setEmail($email)
            ->setRole($role)
            ->setActif(true)
            // Sans cela, MustChangePasswordSubscriber bloquerait toute l'API.
            ->setMustChangePassword(false)
            ->setPassword('hachage-non-utilise-par-loginUser');

        $this->em->persist($utilisateur);

        return $utilisateur;
    }

    private function creerActivite(Project $projet, string $intitule, User $responsable): Activity
    {
        $activite = new Activity();
        $activite
            ->setProject($projet)
            ->setIntitule($intitule)
            ->setStatut(StatutActivite::EnCours)
            ->setAvancement(10)
            ->setDateDebut(new \DateTimeImmutable('2026-01-01'))
            ->setDateFin(new \DateTimeImmutable('2026-12-31'))
            ->addAssignation(new ActivityUser($responsable, RoleAssignation::Responsable));

        $this->em->persist($activite);

        return $activite;
    }

    /** @param array<string, mixed> $charge */
    protected function patcher(Activity $activite, array $charge): void
    {
        $this->client->request(
            'PATCH',
            '/api/activities/'.$activite->getId(),
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($charge, \JSON_THROW_ON_ERROR),
        );
    }

    /** @return array<string, mixed> */
    protected function reponseJson(): array
    {
        /** @var array<string, mixed> $charge */
        $charge = json_decode(
            (string) $this->client->getResponse()->getContent(),
            true,
            512,
            \JSON_THROW_ON_ERROR,
        );

        return $charge;
    }
}
