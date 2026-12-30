<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Activity;
use App\Entity\Project;
use App\Repository\ProjectRepository;
use App\Tests\ScenarioWebTestCase;
use Symfony\Component\HttpFoundation\Response;

final class ProjectManagementTest extends ScenarioWebTestCase
{
    public function testUnGestionnaireCreeEtModifieUnProjet(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->client->request(
            'POST',
            '/api/projects',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['nom' => ' Projet mobile '], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $projet = $this->reponseJson()['projet'];
        self::assertSame('Projet mobile', $projet['nom']);

        $this->client->request(
            'PATCH',
            '/api/projects/'.$projet['id'],
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['nom' => 'Projet mobile ANA'], \JSON_THROW_ON_ERROR),
        );

        self::assertResponseIsSuccessful();
        self::assertSame('Projet mobile ANA', $this->reponseJson()['projet']['nom']);
    }

    public function testUnAgentNePeutPasGererLesProjets(): void
    {
        $projetId = $this->activiteDeLAgent->getProject()?->getId();
        self::assertNotNull($projetId);
        $this->client->loginUser($this->agent);

        $this->client->request(
            'POST',
            '/api/projects',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['nom' => 'Interdit'], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request(
            'PATCH',
            '/api/projects/'.$projetId,
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode(['nom' => 'Interdit'], \JSON_THROW_ON_ERROR),
        );
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->request('DELETE', '/api/projects/'.$projetId);
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testUnGestionnaireSupprimeUnProjetSansActivite(): void
    {
        $projet = new Project('Projet vide');
        $this->em->persist($projet);
        $this->em->flush();
        $projetId = $projet->getId();

        $this->client->loginUser($this->gestionnaire);
        $this->client->request('DELETE', '/api/projects/'.$projetId);

        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);
        $this->em->clear();
        self::assertNull(
            static::getContainer()->get(ProjectRepository::class)->find($projetId),
        );
    }

    public function testLaSuppressionEstRefuseeSiLeProjetAUneActiviteSupprimeeLogiquement(): void
    {
        $projet = new Project('Projet avec historique');
        $activite = new Activity();
        $activite
            ->setProject($projet)
            ->setIntitule('Activité supprimée')
            ->setDeletedAt(new \DateTimeImmutable());
        $this->em->persist($projet);
        $this->em->persist($activite);
        $this->em->flush();

        $this->client->loginUser($this->gestionnaire);
        $this->client->request('DELETE', '/api/projects/'.$projet->getId());

        self::assertResponseStatusCodeSame(Response::HTTP_CONFLICT);
        self::assertStringContainsString('activité', $this->reponseJson()['message']);
    }

    public function testUnNomDeProjetVideOuDejaUtiliseEstRefuse(): void
    {
        $this->client->loginUser($this->gestionnaire);

        foreach (['  ', 'ETTU ANSD'] as $nom) {
            $this->client->request(
                'POST',
                '/api/projects',
                server: ['CONTENT_TYPE' => 'application/json'],
                content: json_encode(['nom' => $nom], \JSON_THROW_ON_ERROR),
            );

            self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}
