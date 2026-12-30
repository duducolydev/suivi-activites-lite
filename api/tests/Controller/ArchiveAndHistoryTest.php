<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\Activity;
use App\Tests\ScenarioWebTestCase;
use Symfony\Component\HttpFoundation\Response;

/**
 * Critère d'acceptation 6 du §13 : l'archivage fait disparaître les activités
 * de la grille, elles réapparaissent dans les archives et peuvent être
 * restaurées. Plus le journal du §8 et la création du §4.3.
 */
final class ArchiveAndHistoryTest extends ScenarioWebTestCase
{
    /** @param array<string, mixed> $charge */
    private function poster(string $url, array $charge): void
    {
        $this->client->request(
            'POST',
            $url,
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($charge, \JSON_THROW_ON_ERROR),
        );
    }

    /** @return list<array<string, mixed>> */
    private function grille(bool $archivees = false): array
    {
        $this->client->request('GET', '/api/activities'.($archivees ? '?archived=1' : ''));

        return $this->reponseJson()['activites'];
    }

    public function testUnAgentNePeutPasArchiver(): void
    {
        $this->client->loginUser($this->agent);
        $this->poster('/api/activities/archive', ['ids' => [$this->activiteDeLAgent->getId()]]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testArchiverRetireDeLaGrilleEtRemplitLesArchives(): void
    {
        $this->client->loginUser($this->gestionnaire);

        self::assertCount(2, $this->grille());
        self::assertCount(1, $this->grille(archivees: true));

        $this->poster('/api/activities/archive', [
            'ids' => [$this->activiteDeLAgent->getId()],
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->reponseJson()['nombre']);

        self::assertCount(1, $this->grille());
        self::assertCount(2, $this->grille(archivees: true));
    }

    public function testRestaurerRamèneLActiviteDansLaGrille(): void
    {
        $this->client->loginUser($this->gestionnaire);

        $this->poster('/api/activities/restore', [
            'ids' => [$this->activiteArchivee->getId()],
        ]);

        self::assertResponseIsSuccessful();
        self::assertSame(1, $this->reponseJson()['nombre']);
        self::assertCount(3, $this->grille());
        self::assertCount(0, $this->grille(archivees: true));
    }

    public function testActiviteArchiveeRestaureeEtCompleteePasseTerminee(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->activiteArchivee->setEcheance(new \DateTimeImmutable('2000-01-01'));
        $this->em->flush();

        $this->poster('/api/activities/restore', [
            'ids' => [$this->activiteArchivee->getId()],
        ]);
        self::assertResponseIsSuccessful();

        $this->patcher($this->activiteArchivee, ['avancement' => 100]);

        self::assertResponseIsSuccessful();
        self::assertSame('Terminé', $this->reponseJson()['activite']['statut']);
        self::assertFalse($this->reponseJson()['activite']['enRetard']);
    }

    public function testArchiverUneActiviteDejaArchiveeNeFaitRien(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->poster('/api/activities/archive', [
            'ids' => [$this->activiteArchivee->getId()],
        ]);

        self::assertSame(0, $this->reponseJson()['nombre']);
    }

    public function testArchiverPlusieursActivitesEnUneFois(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->poster('/api/activities/archive', [
            'ids' => [
                $this->activiteDeLAgent->getId(),
                $this->activiteDUnAutre->getId(),
            ],
        ]);

        self::assertSame(2, $this->reponseJson()['nombre']);
        self::assertCount(0, $this->grille());
    }

    public function testUneListeDIdentifiantsInvalideEstRejetee(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->poster('/api/activities/archive', ['ids' => 'tout']);

        self::assertResponseStatusCodeSame(Response::HTTP_BAD_REQUEST);
    }

    public function testLaSuppressionEstLogiqueEtReserveeAuGestionnaire(): void
    {
        $this->client->loginUser($this->agent);
        $this->client->request('DELETE', '/api/activities/'.$this->activiteDeLAgent->getId());
        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);

        $this->client->loginUser($this->gestionnaire);
        $this->client->request('DELETE', '/api/activities/'.$this->activiteDeLAgent->getId());
        self::assertResponseStatusCodeSame(Response::HTTP_NO_CONTENT);

        self::assertCount(1, $this->grille());

        // Rien n'est effacé physiquement : la ligne existe encore, masquée par
        // le filtre Doctrine.
        $this->em->clear();
        $this->em->getFilters()->disable('soft_delete');
        $rechargee = $this->em->find(Activity::class, $this->activiteDeLAgent->getId());
        self::assertNotNull($rechargee);
        self::assertNotNull($rechargee->getDeletedAt());
    }

    public function testUnGestionnaireCreeUneActivite(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->poster('/api/activities', [
            'projet' => 'Nouveau projet',
            'intitule' => 'Rédiger les TDR',
            'echeance' => '2027-03-31',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_CREATED);
        $activite = $this->reponseJson()['activite'];

        self::assertSame('Nouveau projet', $activite['projet']);
        self::assertSame('Rédiger les TDR', $activite['intitule']);
        self::assertSame('2027-03-31', $activite['echeance']);
        // Une activité naît « Non démarré » (§12.1).
        self::assertSame('Non démarré', $activite['statut']);
    }

    public function testUnAgentNeCreePasDActivite(): void
    {
        $this->client->loginUser($this->agent);
        $this->poster('/api/activities', [
            'projet' => 'Interdit',
            'intitule' => 'Interdit',
        ]);

        self::assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
    }

    public function testUneActiviteSansIntituleEstRefusee(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->poster('/api/activities', ['projet' => 'Un projet', 'intitule' => '  ']);

        self::assertResponseStatusCodeSame(Response::HTTP_UNPROCESSABLE_ENTITY);
    }

    /** §8 : chaque modification laisse une ligne de journal. */
    public function testLeJournalRetraceLesModifications(): void
    {
        $this->client->loginUser($this->agent);
        $this->patcher($this->activiteDeLAgent, ['statut' => 'Terminé']);
        $this->patcher($this->activiteDeLAgent, ['observations' => 'Bouclé']);

        $this->client->request(
            'GET',
            '/api/activities/'.$this->activiteDeLAgent->getId().'/logs',
        );

        self::assertResponseIsSuccessful();
        $lignes = $this->reponseJson()['lignes'];

        self::assertCount(2, $lignes);
        // Plus récent en premier.
        self::assertSame('Observations', $lignes[0]['champ']);
        self::assertSame('Statut', $lignes[1]['champ']);
        self::assertSame('En cours', $lignes[1]['ancienneValeur']);
        self::assertSame('Terminé', $lignes[1]['nouvelleValeur']);
        self::assertSame('Doudou COLY', $lignes[1]['par']);
    }

    public function testLeJournalEnregistreLArchivage(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->poster('/api/activities/archive', [
            'ids' => [$this->activiteDeLAgent->getId()],
        ]);

        $this->client->request(
            'GET',
            '/api/activities/'.$this->activiteDeLAgent->getId().'/logs',
        );

        $champs = array_column($this->reponseJson()['lignes'], 'champ');
        self::assertContains('Archivage', $champs);
    }

    public function testLeJournalEnregistreUnChangementDeResponsable(): void
    {
        $this->client->loginUser($this->gestionnaire);
        $this->patcher($this->activiteDeLAgent, [
            'responsables' => [$this->autreAgent->getId()],
        ]);

        $this->client->request(
            'GET',
            '/api/activities/'.$this->activiteDeLAgent->getId().'/logs',
        );

        $lignes = $this->reponseJson()['lignes'];
        $responsables = array_values(
            array_filter($lignes, static fn (array $l): bool => 'Responsables' === $l['champ']),
        );

        self::assertCount(1, $responsables);
        self::assertSame('Doudou COLY', $responsables[0]['ancienneValeur']);
        self::assertSame('Moussa SOUNG', $responsables[0]['nouvelleValeur']);
    }
}
